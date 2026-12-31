import DOMPurify from 'dompurify'

const TOEGESTAAN = {
  ALLOWED_TAGS: [
    'p',
    'br',
    'strong',
    'b',
    'em',
    'i',
    'u',
    'ul',
    'ol',
    'li',
    'h2',
    'h3',
    'h4',
    'blockquote',
    'a',
    'span',
  ],
  ALLOWED_ATTR: ['href', 'title', 'rel', 'target'],
  ALLOW_DATA_ATTR: false,
  FORBID_TAGS: ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'svg', 'math', 'link', 'meta', 'base'],
}

DOMPurify.addHook('afterSanitizeAttributes', (node) => {
  if (!(node instanceof Element) || node.tagName !== 'A') return
  const href = node.getAttribute('href') || ''
  if (!/^(https?:|mailto:|#)/i.test(href)) node.removeAttribute('href')
  node.setAttribute('rel', 'noopener noreferrer')
  if (node.getAttribute('target') === '_blank') return
  node.removeAttribute('target')
})

/** Laat alleen een vaste HTML-subset van een infokaart door. */
export function veiligeInfokaartHtml(html: string): string {
  const schoon = DOMPurify.sanitize(html, TOEGESTAAN)
  return typeof schoon === 'string' ? schoon : ''
}
