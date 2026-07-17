const API_URL = '/api/articles.php'
const FALLBACK_URL = '/data/articles.json'
const LOCAL_KEY = 'kryptohelp_news_articles'

const isLocalFallbackAllowed = () => {
  const host = window.location.hostname
  return window.location.protocol === 'file:' || host === 'localhost' || host === '127.0.0.1' || host === '::1'
}

const readLocalArticles = () => {
  if (!isLocalFallbackAllowed()) return null
  try {
    const saved = localStorage.getItem(LOCAL_KEY)
    return saved ? JSON.parse(saved) : null
  } catch {
    return null
  }
}

export const slugify = (value) => String(value || '')
  .normalize('NFD')
  .replace(/[\u0300-\u036f]/g, '')
  .toLowerCase()
  .replace(/[^a-z0-9]+/g, '-')
  .replace(/^-+|-+$/g, '')
  .slice(0, 90)

export const textToBlocks = (text) => String(text || '')
  .split(/\n{2,}/)
  .map((item) => item.trim())
  .filter(Boolean)
  .map((item) => {
    if (item.startsWith('## ')) return { type: 'heading', text: item.replace(/^##\s+/, '') }
    return { type: 'paragraph', text: item }
  })

export const blocksToText = (blocks) => (Array.isArray(blocks) ? blocks : [])
  .map((block) => {
    if (block?.type === 'heading') return `## ${block.text || ''}`
    return block?.text || ''
  })
  .filter(Boolean)
  .join('\n\n')

export const normalizeArticle = (article = {}) => {
  const title = String(article.title || '').trim()
  const slug = slugify(article.slug || title)
  const date = String(article.date || new Date().toISOString().slice(0, 10))

  return {
    id: String(article.id || `article_${Date.now()}`),
    slug,
    title,
    excerpt: String(article.excerpt || '').trim(),
    category: String(article.category || 'News').trim(),
    author: String(article.author || 'KryptoHelp Redaktion').trim(),
    date,
    image: String(article.image || '/news-assets/kryptohelp-ezb.png').trim(),
    imageAlt: String(article.imageAlt || title).trim(),
    body: Array.isArray(article.body) ? article.body.map((block) => ({
      type: block?.type === 'heading' ? 'heading' : 'paragraph',
      text: String(block?.text || '').trim(),
    })).filter((block) => block.text) : textToBlocks(article.bodyText || ''),
    published: article.published !== false,
    updatedAt: String(article.updatedAt || new Date().toISOString()),
  }
}

export const sortArticles = (articles) => [...(Array.isArray(articles) ? articles : [])]
  .map(normalizeArticle)
  .sort((left, right) => {
    const byDate = new Date(`${right.date}T12:00:00`) - new Date(`${left.date}T12:00:00`)
    if (byDate !== 0) return byDate
    return right.updatedAt.localeCompare(left.updatedAt)
  })

export const createEmptyArticle = () => normalizeArticle({
  id: `article_${Date.now()}`,
  title: '',
  slug: '',
  category: 'News',
  author: 'KryptoHelp Redaktion',
  date: new Date().toISOString().slice(0, 10),
  image: '/news-assets/kryptohelp-ezb.png',
  imageAlt: '',
  excerpt: '',
  body: [],
  published: false,
})

const fetchJson = async (url, options) => {
  const response = await fetch(url, { cache: 'no-store', credentials: 'same-origin', ...options })
  if (!response.ok) throw new Error(`HTTP ${response.status}`)
  return response.json()
}

export const loadArticles = async () => {
  const local = readLocalArticles()
  if (local) return sortArticles(local)

  try {
    const payload = await fetchJson(API_URL)
    if (payload?.ok === false) throw new Error(payload.error || 'Artikel API nicht erreichbar.')
    if (Array.isArray(payload?.articles)) return sortArticles(payload.articles)
  } catch {
    // The Vite dev server serves PHP as a static file, so fall through to JSON.
  }

  const payload = await fetchJson(FALLBACK_URL)
  return sortArticles(Array.isArray(payload?.articles) ? payload.articles : payload)
}

export const verifyAdmin = async (password) => {
  try {
    const payload = await fetchJson(API_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'login', password }),
    })
    if (payload?.ok) return { ok: true }
    return { ok: false, error: payload?.error || 'Passwort ist nicht korrekt.' }
  } catch (error) {
    return { ok: false, error: error.message || 'Admin API nicht erreichbar.' }
  }
}

export const saveArticles = async (articles, password = '') => {
  const normalized = sortArticles(articles)

  try {
    const payload = await fetchJson(API_URL, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'save', password, articles: normalized }),
    })
    if (payload?.ok === false) return { ok: false, error: payload.error || 'Speichern fehlgeschlagen.' }
    localStorage.removeItem(LOCAL_KEY)
    return { ok: true, articles: sortArticles(payload.articles || normalized) }
  } catch (error) {
    return { ok: false, error: error.message || 'Speichern fehlgeschlagen.' }
  }
}
