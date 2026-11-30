import { execFileSync } from 'node:child_process'
import { mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import { pathToFileURL } from 'node:url'

function inventory(entries) {
  if (!Array.isArray(entries)) throw new Error('Invalid inventory')
  const result = new Map()
  for (const entry of entries) {
    if (
      typeof entry.Path !== 'string' ||
      /[\r\n\0]/.test(entry.Path) ||
      entry.Path.split('/').some((part) => ['', '.', '..'].includes(part)) ||
      entry.IsDir !== false ||
      !Number.isSafeInteger(entry.Size) ||
      entry.Size < 0 ||
      !Number.isFinite(Date.parse(entry.ModTime)) ||
      result.has(entry.Path)
    ) {
      throw new Error('Invalid or duplicate inventory entry')
    }
    result.set(entry.Path, entry)
  }
  return result
}

export function planMirror(sourceEntries, destinationEntries, report) {
  const source = inventory(sourceEntries)
  const destination = inventory(destinationEntries)
  if (source.size === 0) throw new Error('Source is empty; refusing to mirror')

  const expected = new Map([...destination.keys()].map((path) => [path, '-']))
  for (const path of source.keys()) {
    expected.set(path, destination.has(path) ? '=' : '+')
  }
  const uploads = []
  const candidates = []
  for (const line of report.split('\n')) {
    if (line === '') continue
    const symbol = line[0]
    const path = line.slice(2)
    if (line[1] !== ' ' || !expected.has(path) || expected.get(path) !== symbol) {
      throw new Error(`Unexpected dry-run result: ${line}`)
    }
    expected.delete(path)
    if (symbol === '+') uploads.push(path)
    if (symbol === '-') candidates.push(destination.get(path))
  }
  if (expected.size !== 0) throw new Error('Incomplete dry-run report')

  candidates.sort(
    (a, b) =>
      Date.parse(a.ModTime) - Date.parse(b.ModTime) || a.Path.localeCompare(b.Path)
  )
  const budget = Math.floor(destination.size / 1000)
  return {
    uploads,
    deletions: candidates.slice(0, budget),
    deferred: Math.max(0, candidates.length - budget),
    budget,
    sourceCount: source.size,
    destinationCount: destination.size,
  }
}

export function mirror(client, { dryRun = false, log = console.log } = {}) {
  const source = client.listSource()
  const destination = client.listDestination()
  if (inventory(source).size === 0) throw new Error('Source is empty; refusing to mirror')
  inventory(destination)
  const plan = planMirror(source, destination, client.preview())
  log(
    JSON.stringify({
      event: 'plan',
      sourceCount: plan.sourceCount,
      destinationCount: plan.destinationCount,
      uploads: plan.uploads.length,
      budget: plan.budget,
      deferred: plan.deferred,
      deletions: plan.deletions.map(({ Path }) => Path),
    })
  )
  if (dryRun) return plan

  if (plan.uploads.length > 0) client.copy(plan.uploads)
  if (plan.deletions.length > 0 && inventory(client.listSource()).size === 0) {
    throw new Error('Source became empty; refusing to delete')
  }
  let deleted = 0
  for (const entry of plan.deletions) {
    if (client.sourceContains(entry.Path)) continue
    client.assertDestinationUnchanged(entry)
    client.delete(entry.Path)
    deleted++
  }
  log(JSON.stringify({ event: 'complete', copied: plan.uploads.length, deleted }))
  return plan
}

export class Rclone {
  constructor(source, destination, workDir) {
    if (!source || !destination || source === destination) {
      throw new Error('Distinct source and destination are required')
    }
    this.source = source.replace(/\/+$/, '')
    this.destination = destination.replace(/\/+$/, '')
    if (this.source === this.destination) throw new Error('Source equals destination')
    this.workDir = workDir
  }

  run(args) {
    return execFileSync(
      'rclone',
      [...args, '--retries', '1', '--use-server-modtime', '--s3-no-check-bucket'],
      {
        encoding: 'utf8',
        maxBuffer: 256 * 1024 * 1024,
        stdio: ['ignore', 'pipe', 'inherit'],
      }
    )
  }

  list(remote, paths) {
    const args = ['lsjson', remote, '--recursive', '--files-only', '--hash']
    if (paths) args.push('--files-from-raw', this.fileList(paths))
    return JSON.parse(this.run(args))
  }

  listSource() {
    return this.list(this.source)
  }

  listDestination() {
    return this.list(this.destination)
  }

  fileList(paths) {
    const path = join(this.workDir, 'files.txt')
    writeFileSync(path, paths.join('\n') + '\n')
    return path
  }

  preview() {
    const report = join(this.workDir, 'preview.txt')
    this.run([
      'sync',
      this.source,
      this.destination,
      '--dry-run',
      '--checksum',
      '--immutable',
      '--combined',
      report,
    ])
    return readFileSync(report, 'utf8')
  }

  copy(paths) {
    this.run([
      'copy',
      this.source,
      this.destination,
      '--checksum',
      '--immutable',
      '--files-from-raw',
      this.fileList(paths),
    ])
    const remaining = this.list(this.source, paths)
    if (remaining.length !== paths.length)
      throw new Error('Source changed during copying')
  }

  sourceContains(path) {
    return inventory(this.list(this.source, [path])).has(path)
  }

  assertDestinationUnchanged(entry) {
    const current = inventory(this.list(this.destination, [entry.Path])).get(entry.Path)
    if (
      !current ||
      current.Size !== entry.Size ||
      current.ModTime !== entry.ModTime ||
      JSON.stringify(current.Hashes) !== JSON.stringify(entry.Hashes)
    ) {
      throw new Error(`Destination changed before deletion: ${entry.Path}`)
    }
  }

  delete(path) {
    this.run(['deletefile', `${this.destination}/${path}`])
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(process.argv[1]).href) {
  const workDir = mkdtempSync(join(tmpdir(), 's3-mirror-'))
  try {
    const dryRun = process.env.S3_MIRROR_DRY_RUN ?? 'true'
    if (!['true', 'false'].includes(dryRun)) throw new Error('Invalid S3_MIRROR_DRY_RUN')
    mirror(
      new Rclone(
        process.env.S3_MIRROR_SOURCE,
        process.env.S3_MIRROR_DESTINATION,
        workDir
      ),
      {
        dryRun: dryRun === 'true',
      }
    )
  } catch (error) {
    console.error(JSON.stringify({ event: 'failed', message: error.message }))
    process.exitCode = 1
  } finally {
    rmSync(workDir, { recursive: true, force: true })
  }
}
