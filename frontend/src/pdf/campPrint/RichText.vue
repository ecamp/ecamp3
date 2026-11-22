<script>
import PdfComponent from '@/pdf/PdfComponent.js'
import RichTextList from './RichTextList.vue'
import HTML from 'html-parse-stringify'
import { decode } from 'html-entities'
import { h } from 'vue'

const BLOCK_TAGS = [
  'img',
  'p',
  'h1',
  'h2',
  'h3',
  'h4',
  'h5',
  'h6',
  'ul',
  'ol',
  'li',
  'div',
  'blockquote',
  'pre',
  'table',
  'thead',
  'tbody',
  'tr',
  'td',
  'th',
  'hr',
]
const NBSP = '\u00a0'
const INLINE_CLASSES = {
  strong: 'bold',
  b: 'bold',
  em: 'italic',
  i: 'italic',
  u: 'underlined',
  s: 'strikethrough',
  strike: 'strikethrough',
  del: 'strikethrough',
}

function isTag(node, names) {
  return node.type === 'tag' && names.includes(node.name)
}

function isBlock(node) {
  return isTag(node, BLOCK_TAGS)
}

function isBlank(node) {
  return node.type === 'text' && !node.content.trim()
}

function endsWithBreak(nodes) {
  const last = nodes[nodes.length - 1]
  if (!last || last.type !== 'tag') return false
  return isTag(last, ['br']) || endsWithBreak(last.children)
}

function renderInline(node, context) {
  if (node.type === 'text') {
    return decode(node.content, { scope: 'strict' })
  }
  if (isTag(node, ['br'])) {
    return h('Text', {}, '\n')
  }
  const className = INLINE_CLASSES[node.name]
  const compactClassName = context.compact && className ? className + '-compact' : ''
  return h(
    'Text',
    className ? { class: [className, compactClassName].filter(Boolean).join(' ') } : {},
    renderInlineChildren(node, context)
  )
}

function renderInlineChildren(node, context) {
  if (!node.children.length) return [NBSP]
  return node.children.map((child) => renderInline(child, context))
}

function renderParagraph(nodes, context, className = 'p') {
  const parts = nodes.flatMap(splitImageParents)
  if (parts.some((node) => isTag(node, ['img']))) {
    const blocks = []
    let text = []
    const flush = () => {
      if (text.length) blocks.push(renderParagraph(text, context, className))
      text = []
    }
    for (const node of parts) {
      if (isTag(node, ['img'])) {
        flush()
        blocks.push(renderImage(node, context))
      } else {
        text.push(node)
      }
    }
    flush()
    return blocks
  }
  const children = nodes.map((node) => renderInline(node, context))
  if (!nodes.length || endsWithBreak(nodes)) children.push(NBSP)
  const compactClassName = context.compact ? className + '-compact' : ''
  return h(
    'Text',
    { class: [className, compactClassName].filter(Boolean).join(' ') },
    children
  )
}

function renderBlocks(nodes, context) {
  const blocks = []
  let inlineRun = []
  const flushInlineRun = () => {
    if (inlineRun.some((node) => !isBlank(node))) {
      blocks.push(renderParagraph(inlineRun, context))
    }
    inlineRun = []
  }
  for (const node of nodes.flatMap((node) =>
    isBlock(node) ? [node] : splitImageParents(node)
  )) {
    if (isBlock(node)) {
      flushInlineRun()
      blocks.push(renderBlock(node, context))
    } else {
      inlineRun.push(node)
    }
  }
  flushInlineRun()
  return blocks
}

function renderBlock(node, context) {
  if (isTag(node, ['img'])) {
    return renderImage(node, context)
  }
  if (isTag(node, ['p'])) {
    return renderParagraph(node.children, context)
  }
  if (isTag(node, ['h1', 'h2', 'h3'])) {
    return renderParagraph(node.children, context, node.name)
  }
  if (isTag(node, ['ul', 'ol'])) {
    return h(RichTextList, { list: node, context, renderBlocks })
  }
  return h('View', {}, renderBlocks(node.children, context))
}

function splitImageParents(node) {
  if (node.type !== 'tag' || node.name === 'img') return [node]
  const result = []
  let children = []
  const flush = () => {
    if (children.length) result.push({ ...node, children })
    children = []
  }
  for (const child of (node.children ?? []).flatMap(splitImageParents)) {
    if (isTag(child, ['img'])) {
      flush()
      result.push(child)
    } else {
      children.push(child)
    }
  }
  flush()
  return result.length ? result : [node]
}

function renderImage(node, context) {
  const src = context.images[node.attrs.src]
  if (!src) throw new Error('Image is missing from PDF preparation')
  const width = Math.min(Number(node.attrs.width) || 400, 400) * 0.75
  return h('Image', {
    src,
    style: { width, maxWidth: '100%', maxHeight: 400, objectFit: 'contain' },
  })
}

export default {
  name: 'RichText',
  extends: PdfComponent,
  inject: { pdfImages: { default: () => ({}) } },
  props: {
    richText: { type: String, default: '' },
    fontSize: { type: Number, default: 10 },
  },
  computed: {
    parsed() {
      return HTML.parse(this.richText)
    },
  },
  render() {
    return renderBlocks(this.parsed, {
      fontSize: this.fontSize,
      depth: 0,
      compact: this.compact,
      images: this.pdfImages,
    })
  },
}
</script>
<style lang="react-pdf">
.p {
  margin-bottom: 3pt;
}
.p-compact {
  margin-bottom: 1pt;
}
.bold {
  font-weight: bold;
}
.italic {
  font-style: italic;
}
.underlined {
  text-decoration: underline;
}
.strikethrough {
  text-decoration: line-through;
}
</style>
