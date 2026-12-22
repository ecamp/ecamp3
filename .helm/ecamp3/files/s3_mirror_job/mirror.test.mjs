import assert from 'node:assert/strict'
import { execFileSync } from 'node:child_process'
import {
  existsSync,
  mkdtempSync,
  readFileSync,
  rmSync,
  utimesSync,
  writeFileSync,
} from 'node:fs'
import { tmpdir } from 'node:os'
import { join } from 'node:path'
import test from 'node:test'
import { mirror, planMirror, Rclone } from './mirror.mjs'

const file = (Path, ModTime = '2020-01-01T00:00:00Z') => ({
  Path,
  ModTime,
  Size: 1,
  IsDir: false,
})

function fixture(count = 2000) {
  const destination = Array.from({ length: count }, (_, i) => file(`hash-${i}`))
  const source = destination.slice(2)
  const report = destination
    .map(({ Path }, i) => `${i < 2 ? '-' : '='} ${Path}`)
    .join('\n')
  return { source, destination, report }
}

function clientFor(data = fixture()) {
  const calls = []
  return {
    calls,
    listSource: () => data.source,
    listDestination: () => data.destination,
    preview: () => data.report,
    copy: (paths) => calls.push(['copy', paths]),
    sourceContains: () => false,
    assertDestinationUnchanged: (entry) => calls.push(['check', entry.Path]),
    delete: (path) => calls.push(['delete', path]),
  }
}

test('deletes only the oldest missing objects within 0.1% of the initial destination', () => {
  const { source, destination, report } = fixture(2999)
  destination[0].ModTime = '2022-01-01T00:00:00Z'
  destination[1].ModTime = '2021-01-01T00:00:00Z'
  const plan = planMirror(source, destination, report)
  assert.equal(plan.budget, 2)
  assert.deepEqual(
    plan.deletions.map(({ Path }) => Path),
    ['hash-1', 'hash-0']
  )
})

test('defers excess deletions and does not increase the budget with new uploads', () => {
  const { source, destination, report } = fixture(1000)
  const uploads = Array.from({ length: 5000 }, (_, i) => file(`new-${i}`))
  const plan = planMirror(
    [...source, ...uploads],
    destination,
    report + '\n' + uploads.map(({ Path }) => `+ ${Path}`).join('\n')
  )
  assert.equal(plan.uploads.length, 5000)
  assert.equal(plan.budget, 1)
  assert.equal(plan.deletions.length, 1)
  assert.equal(plan.deferred, 1)
})

test('does not round small deletion budgets up', () => {
  const { source, destination, report } = fixture(999)
  assert.equal(planMirror(source, destination, report).deletions.length, 0)
})

test('permits the first upload into an empty destination without deletions', () => {
  const plan = planMirror([file('new')], [], '+ new\n')
  assert.deepEqual(plan.uploads, ['new'])
  assert.deepEqual(plan.deletions, [])
})

test('rejects empty sources, changed objects, errors and inconsistent reports', () => {
  assert.throws(() => planMirror([], [file('old')], '- old'), /Source is empty/)
  for (const report of ['* a', '! a', '+ a', '= unknown', '= a\n= a', '']) {
    assert.throws(() => planMirror([file('a')], [file('a')], report))
  }
  assert.throws(() => planMirror([file('../a')], [], '+ ../a'), /Invalid/)
  assert.throws(() => planMirror([file('a\nb')], [], '+ a\nb'), /Invalid/)
  assert.throws(() => planMirror([file('a'), file('a')], [], '+ a'), /duplicate/)
  assert.throws(() => planMirror([file('a', 'invalid')], [], '+ a'), /Invalid/)
})

test('dry-run performs no mutations', () => {
  const client = clientFor()
  mirror(client, { dryRun: true, log: () => {} })
  assert.deepEqual(client.calls, [])
})

test('does not mutate anything when preview fails', () => {
  const client = clientFor()
  client.preview = () => {
    throw new Error('Listing failed')
  }
  assert.throws(() => mirror(client, { log: () => {} }), /Listing failed/)
  assert.deepEqual(client.calls, [])
})

test('copy failure prevents all deletions', () => {
  const data = fixture()
  data.source.push(file('new'))
  data.report += '\n+ new'
  const client = clientFor(data)
  client.copy = () => {
    throw new Error('Upload failed')
  }
  assert.throws(() => mirror(client, { log: () => {} }), /Upload failed/)
  assert.deepEqual(client.calls, [])
})

test('a source which becomes empty prevents all deletions', () => {
  const client = clientFor()
  let listings = 0
  const source = client.listSource()
  client.listSource = () => (++listings === 1 ? source : [])
  assert.throws(() => mirror(client, { log: () => {} }), /Source became empty/)
  assert.deepEqual(client.calls, [])
})

test('copies before deleting and skips candidates which reappear on the source', () => {
  const data = fixture()
  data.source.push(file('new'))
  data.report += '\n+ new'
  const client = clientFor(data)
  client.sourceContains = (path) => path === 'hash-0'
  mirror(client, { log: () => {} })
  assert.deepEqual(client.calls, [
    ['copy', ['new']],
    ['check', 'hash-1'],
    ['delete', 'hash-1'],
  ])
})

test('source check errors and destination changes prevent deletion', () => {
  for (const method of ['sourceContains', 'assertDestinationUnchanged']) {
    const client = clientFor()
    client[method] = () => {
      throw new Error('Check failed')
    }
    assert.throws(() => mirror(client, { log: () => {} }), /Check failed/)
    assert.equal(client.calls.filter(([call]) => call === 'delete').length, 0)
  }
})

const hasRclone = (() => {
  try {
    execFileSync('rclone', ['version'], { stdio: 'ignore' })
    return true
  } catch {
    return false
  }
})()

test(
  'rclone integration: dry-run, immutable copy, bounded ordered deletion and changed contents',
  {
    skip: !hasRclone,
  },
  () => {
    const workDir = mkdtempSync(join(tmpdir(), 's3-mirror-test-'))
    try {
      const source = join(workDir, 'source')
      const destination = join(workDir, 'destination')
      execFileSync('mkdir', ['-p', source, destination])
      for (let i = 0; i < 1000; i++) {
        writeFileSync(join(destination, `hash-${i}`), 'a')
        if (i >= 3) writeFileSync(join(source, `hash-${i}`), 'a')
      }
      for (const i of [0, 1, 2]) {
        const date = new Date(`202${2 - i}-01-01T00:00:00Z`)
        utimesSync(join(destination, `hash-${i}`), date, date)
      }
      writeFileSync(join(source, 'new'), 'new content')
      const client = new Rclone(source, destination, workDir)
      mirror(client, { dryRun: true, log: () => {} })
      assert.equal(existsSync(join(destination, 'new')), false)
      assert.equal(existsSync(join(destination, 'hash-2')), true)
      mirror(client, { log: () => {} })
      assert.equal(readFileSync(join(destination, 'new'), 'utf8'), 'new content')
      assert.equal(existsSync(join(destination, 'hash-2')), false)
      assert.equal(existsSync(join(destination, 'hash-0')), true)
      assert.equal(existsSync(join(destination, 'hash-1')), true)

      writeFileSync(join(source, 'hash-3'), 'b')
      assert.throws(() => mirror(client, { log: () => {} }))
      assert.equal(readFileSync(join(destination, 'hash-3'), 'utf8'), 'a')
      assert.equal(existsSync(join(destination, 'hash-1')), true)
    } finally {
      rmSync(workDir, { recursive: true, force: true })
    }
  }
)
