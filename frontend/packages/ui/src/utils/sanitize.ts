const ALLOWED_TAGS = new Set([
  'p', 'br', 'b', 'strong', 'i', 'em', 'u', 's', 'mark',
  'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
  'ul', 'ol', 'li', 'blockquote', 'hr', 'span', 'div', 'a', 'img',
])

const ALLOWED_ATTRS: Record<string, Set<string>> = {
  a: new Set(['href', 'title', 'target', 'rel']),
  img: new Set(['src', 'alt', 'title']),
}

/**
 * Safe DOM-based HTML sanitizer to prevent XSS on v-html article bodies.
 */
export function sanitizeHtml(dirty: string | null | undefined): string {
  if (!dirty) return ''
  if (typeof window === 'undefined' || typeof DOMParser === 'undefined') {
    return dirty.replace(/<script[\s\S]*?<\/script>/gi, '').replace(/\son\w+="[^"]*"/gi, '')
  }

  const doc = new DOMParser().parseFromString(dirty, 'text/html')

  const cleanNode = (node: Node): void => {
    const children = Array.from(node.childNodes)
    for (const child of children) {
      if (child.nodeType === Node.ELEMENT_NODE) {
        const el = child as HTMLElement
        const tag = el.tagName.toLowerCase()
        if (!ALLOWED_TAGS.has(tag)) {
          if (tag === 'script' || tag === 'style' || tag === 'iframe' || tag === 'object' || tag === 'embed') {
            el.remove()
          } else {
            const frag = doc.createDocumentFragment()
            while (el.firstChild) frag.appendChild(el.firstChild)
            cleanNode(frag)
            el.replaceWith(frag)
          }
          continue
        }

        const allowed = ALLOWED_ATTRS[tag] || new Set<string>()
        for (const attr of Array.from(el.attributes)) {
          const name = attr.name.toLowerCase()
          if (!allowed.has(name)) {
            el.removeAttribute(attr.name)
            continue
          }
          const val = attr.value.trim()
          if ((name === 'href' || name === 'src') && !/^(https?:|\/|#|mailto:)/i.test(val)) {
            el.removeAttribute(attr.name)
          }
        }
        if (tag === 'a') {
          el.setAttribute('rel', 'noopener noreferrer')
        }
        cleanNode(el)
      }
    }
  }

  cleanNode(doc.body)
  return doc.body.innerHTML
}
