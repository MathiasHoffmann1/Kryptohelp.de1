import { useEffect, useMemo, useState } from 'react'
import {
  ArrowLeft,
  ArrowRight,
  CheckCircle2,
  ExternalLink,
  Eye,
  EyeOff,
  FilePenLine,
  Home,
  LockKeyhole,
  LogOut,
  Mail,
  MessageCircle,
  Plus,
  Save,
  Star,
  Trash2,
} from 'lucide-react'
import {
  blocksToText,
  createEmptyArticle,
  loadArticles,
  normalizeArticle,
  saveArticles,
  slugify,
  sortArticles,
  textToBlocks,
  verifyAdmin,
} from './newsApi'

const TRUSTPILOT_URL = 'https://www.trustpilot.com/review/kryptohelp.de'
const MAIN_DOMAIN = 'https://www.kryptohelp.de/'
const CONTACT_URL = 'https://site.kryptohelp.de/contact/'
const EMAIL_ADDRESS = 'info@kryptohelp.de'
const ADMIN_SESSION_KEY = 'kryptohelp_news_admin_unlocked'
const SITE_LINKS = [
  {
    label: 'Trustpilot',
    text: 'Bewertungen ansehen',
    href: TRUSTPILOT_URL,
    icon: Star,
    external: true,
  },
  {
    label: 'Main Site',
    text: 'www.kryptohelp.de',
    href: MAIN_DOMAIN,
    icon: ExternalLink,
    external: true,
  },
  {
    label: 'Kontakt aufnehmen',
    text: 'Direktformular öffnen',
    href: CONTACT_URL,
    icon: MessageCircle,
    external: true,
  },
  {
    label: 'E-Mail',
    text: EMAIL_ADDRESS,
    href: `mailto:${EMAIL_ADDRESS}`,
    icon: Mail,
    external: false,
  },
]

const formatDate = (date) => {
  if (!date) return ''
  return new Intl.DateTimeFormat('de-DE', {
    day: '2-digit',
    month: 'long',
    year: 'numeric',
  }).format(new Date(`${date}T12:00:00`))
}

const readRoute = () => {
  const path = window.location.pathname
  if (path === '/admin' || window.location.hash === '#admin') return { name: 'admin' }

  const match = path.match(/^\/artikel\/([^/]+)/)
  if (match) return { name: 'article', slug: decodeURIComponent(match[1]) }

  return { name: 'home' }
}

function App() {
  const [route, setRoute] = useState(readRoute)
  const [articles, setArticles] = useState([])
  const [loading, setLoading] = useState(true)
  const [loadError, setLoadError] = useState('')

  useEffect(() => {
    const syncRoute = () => setRoute(readRoute())
    window.addEventListener('popstate', syncRoute)
    window.addEventListener('hashchange', syncRoute)
    return () => {
      window.removeEventListener('popstate', syncRoute)
      window.removeEventListener('hashchange', syncRoute)
    }
  }, [])

  useEffect(() => {
    let cancelled = false
    loadArticles()
      .then((rows) => {
        if (cancelled) return
        setArticles(sortArticles(rows))
        setLoadError('')
      })
      .catch((error) => {
        if (cancelled) return
        setLoadError(error.message || 'Artikel konnten nicht geladen werden.')
      })
      .finally(() => {
        if (!cancelled) setLoading(false)
      })

    return () => {
      cancelled = true
    }
  }, [])

  const navigate = (path) => {
    window.history.pushState({}, '', path)
    setRoute(readRoute())
    window.scrollTo({ top: 0, behavior: 'smooth' })
  }

  const publishedArticles = useMemo(
    () => sortArticles(articles).filter((article) => article.published),
    [articles],
  )

  const activeArticle = route.name === 'article'
    ? publishedArticles.find((article) => article.slug === route.slug)
    : null

  return (
    <div className="news-app">
      <SiteHeader navigate={navigate} />

      {route.name === 'admin' ? (
        <AdminView articles={articles} setArticles={setArticles} navigate={navigate} />
      ) : route.name === 'article' ? (
        <ArticleView article={activeArticle} navigate={navigate} />
      ) : (
        <HomeView
          articles={publishedArticles}
          loading={loading}
          loadError={loadError}
          navigate={navigate}
        />
      )}
    </div>
  )
}

function SiteHeader({ navigate }) {
  return (
    <header className="site-header">
      <button className="brand-link" type="button" onClick={() => navigate('/')}>
        <span className="brand-mark">K</span>
        <span>
          <strong>KryptoHelp.de</strong>
          <small>News</small>
        </span>
      </button>

      <nav className="site-nav" aria-label="Hauptnavigation">
        <button type="button" onClick={() => navigate('/')} title="Startseite">
          <Home size={17} />
          <span>Start</span>
        </button>
        <a href={MAIN_DOMAIN} title="KryptoHelp.de öffnen">
          <ExternalLink size={17} />
          <span>Hauptseite</span>
        </a>
      </nav>
    </header>
  )
}

function HomeView({ articles, loading, loadError, navigate }) {
  const featured = articles[0]
  const latest = articles.slice(0, 4)

  if (loading) {
    return (
      <main className="site-main">
        <div className="loading-state">Artikel werden geladen...</div>
      </main>
    )
  }

  return (
    <main className="site-main">
      {loadError && <div className="notice error">{loadError}</div>}

      <section className="home-intro" aria-label="KryptoHelp.de News">
        <div>
          <span className="section-kicker">Aktuell</span>
          <h1>News und Hinweise von KryptoHelp.de</h1>
          <p>
            Kurze Beiträge zu Online-Betrug, Verbraucherschutz und sicheren nächsten Schritten.
          </p>
        </div>
        <ResourceLinks variant="home" />
      </section>

      {featured ? (
        <section className="news-hero" aria-label="Aktueller Hauptartikel">
          <button
            className="featured-article"
            type="button"
            onClick={() => navigate(`/artikel/${featured.slug}`)}
          >
            <img src={featured.image} alt={featured.imageAlt || featured.title} />
            <span className="featured-overlay" />
            <span className="featured-content">
              <span className="article-meta">
                <span>{featured.category}</span>
                <span>{formatDate(featured.date)}</span>
              </span>
              <strong>{featured.title}</strong>
              <span>{featured.excerpt}</span>
            </span>
          </button>

          <aside className="latest-panel" aria-label="Neueste Artikel">
            <div className="section-kicker">Neueste Beiträge</div>
            <h2>Aktuelle Meldungen</h2>
            <div className="latest-list">
              {latest.map((article) => (
                <button
                  type="button"
                  key={article.id}
                  onClick={() => navigate(`/artikel/${article.slug}`)}
                >
                  <span>{article.category}</span>
                  <strong>{article.title}</strong>
                </button>
              ))}
            </div>
          </aside>
        </section>
      ) : (
        <section className="empty-news">
          <FilePenLine size={42} />
          <h1>Noch keine Artikel veröffentlicht</h1>
          <p>Veröffentlichte Beiträge erscheinen automatisch auf dieser Startseite.</p>
        </section>
      )}

      <section className="article-section">
        <div className="section-heading">
          <div>
            <span className="section-kicker">Beiträge</span>
            <h2>Alle Artikel</h2>
          </div>
          <a className="domain-link" href={MAIN_DOMAIN}>
            <ExternalLink size={16} />
            KryptoHelp.de
          </a>
        </div>

        <div className="article-grid">
          {articles.map((article) => (
            <ArticleCard article={article} key={article.id} navigate={navigate} />
          ))}
        </div>
      </section>
    </main>
  )
}

function ArticleCard({ article, navigate }) {
  return (
    <article className="article-card">
      <button type="button" onClick={() => navigate(`/artikel/${article.slug}`)}>
        <img src={article.image} alt={article.imageAlt || article.title} />
        <span className="article-card-body">
          <span className="article-meta">
            <span>{article.category}</span>
            <span>{formatDate(article.date)}</span>
          </span>
          <strong>{article.title}</strong>
          <span>{article.excerpt}</span>
          <span className="read-more">
            Lesen <ArrowRight size={15} />
          </span>
        </span>
      </button>
    </article>
  )
}

function ArticleView({ article, navigate }) {
  if (!article) {
    return (
      <main className="site-main">
        <section className="not-found">
          <h1>Artikel nicht gefunden</h1>
          <p>Der Beitrag ist nicht veröffentlicht oder wurde verschoben.</p>
          <button type="button" onClick={() => navigate('/')}>
            <ArrowLeft size={16} />
            Zur Übersicht
          </button>
        </section>
      </main>
    )
  }

  return (
    <main className="article-page">
      <article className="article-detail">
        <button className="back-button" type="button" onClick={() => navigate('/')}>
          <ArrowLeft size={16} />
          Zur Übersicht
        </button>

        <header className="article-detail-header">
          <div className="article-meta">
            <span>{article.category}</span>
            <span>{formatDate(article.date)}</span>
            <span>{article.author}</span>
          </div>
          <h1>{article.title}</h1>
          <p>{article.excerpt}</p>
        </header>

        <img className="article-hero-image" src={article.image} alt={article.imageAlt || article.title} />

        <div className="article-body">
          {article.body.map((block, index) => {
            const key = `${block.type}-${index}`
            if (block.type === 'heading') return <h2 key={key}>{block.text}</h2>
            return <p key={key}>{block.text}</p>
          })}
        </div>

        <footer className="article-cta">
          <div>
            <strong>Weitere Informationen und Kontakt</strong>
            <span>Nutzen Sie diese Links für Bewertungen, Hauptseite, Kontaktformular oder direkte E-Mail.</span>
          </div>
          <ResourceLinks variant="article" />
        </footer>
      </article>
    </main>
  )
}

function ResourceLinks({ variant }) {
  return (
    <div className={`resource-links ${variant || ''}`}>
      {SITE_LINKS.map((link) => {
        const Icon = link.icon
        return (
          <a
            href={link.href}
            key={link.label}
            target={link.external ? '_blank' : undefined}
            rel={link.external ? 'noreferrer' : undefined}
          >
            <Icon size={17} />
            <span>
              <strong>{link.label}</strong>
              <small>{link.text}</small>
            </span>
          </a>
        )
      })}
    </div>
  )
}

function AdminView({ articles, setArticles, navigate }) {
  const [unlocked, setUnlocked] = useState(() => sessionStorage.getItem(ADMIN_SESSION_KEY) === 'true')
  const [password, setPassword] = useState('')
  const [authError, setAuthError] = useState('')
  const [saving, setSaving] = useState(false)
  const [status, setStatus] = useState('')
  const [activeId, setActiveId] = useState(() => articles[0]?.id || '')
  const [draft, setDraft] = useState(() => articleToDraft(articles[0] || createEmptyArticle()))

  useEffect(() => {
    if (!activeId && articles[0]) {
      setActiveId(articles[0].id)
      setDraft(articleToDraft(articles[0]))
    }
  }, [activeId, articles])

  const selectArticle = (article) => {
    setActiveId(article.id)
    setDraft(articleToDraft(article))
    setStatus('')
  }

  const startNewArticle = () => {
    const blank = createEmptyArticle()
    setActiveId(blank.id)
    setDraft(articleToDraft(blank))
    setStatus('Neuer Artikel angelegt. Zum Veröffentlichen speichern.')
  }

  const updateDraft = (field, value) => {
    setDraft((current) => {
      const next = { ...current, [field]: value }
      if (field === 'title' && (!current.slug || current.slug === slugify(current.title))) {
        next.slug = slugify(value)
      }
      return next
    })
  }

  const handleLogin = async (event) => {
    event.preventDefault()
    setAuthError('')
    const result = await verifyAdmin(password)
    if (result.ok) {
      sessionStorage.setItem(ADMIN_SESSION_KEY, 'true')
      setUnlocked(true)
      setStatus(result.localOnly ? 'Lokaler Adminmodus aktiv.' : 'Adminbereich entsperrt.')
      return
    }
    setAuthError(result.error || 'Passwort ist nicht korrekt.')
  }

  const handleSave = async () => {
    const normalized = normalizeArticle({
      ...draft,
      body: textToBlocks(draft.bodyText),
      updatedAt: new Date().toISOString(),
    })

    if (!normalized.title || !normalized.slug) {
      setStatus('Titel und URL-Slug sind erforderlich.')
      return
    }

    setSaving(true)
    setStatus('')
    const nextArticles = sortArticles(
      articles.some((article) => article.id === normalized.id)
        ? articles.map((article) => (article.id === normalized.id ? normalized : article))
        : [normalized, ...articles],
    )

    const result = await saveArticles(nextArticles, password)
    setSaving(false)
    if (!result.ok) {
      setStatus(result.error || 'Speichern fehlgeschlagen.')
      return
    }

    const saved = sortArticles(result.articles || nextArticles)
    setArticles(saved)
    setActiveId(normalized.id)
    setDraft(articleToDraft(saved.find((article) => article.id === normalized.id) || normalized))
    setStatus(result.localOnly ? 'Lokal gespeichert. Auf dem Server wird PHP benötigt.' : 'Artikel gespeichert.')
  }

  const handleDelete = async (articleId) => {
    if (!window.confirm('Diesen Artikel löschen?')) return
    const nextArticles = articles.filter((article) => article.id !== articleId)
    setSaving(true)
    const result = await saveArticles(nextArticles, password)
    setSaving(false)
    if (!result.ok) {
      setStatus(result.error || 'Löschen fehlgeschlagen.')
      return
    }
    const saved = sortArticles(result.articles || nextArticles)
    setArticles(saved)
    const nextActive = saved[0] || createEmptyArticle()
    setActiveId(nextActive.id)
    setDraft(articleToDraft(nextActive))
    setStatus('Artikel gelöscht.')
  }

  const handleLogout = () => {
    sessionStorage.removeItem(ADMIN_SESSION_KEY)
    setUnlocked(false)
    setPassword('')
    setStatus('')
  }

  if (!unlocked) {
    return (
      <main className="admin-auth">
        <form className="admin-auth-panel" onSubmit={handleLogin}>
          <div className="admin-auth-icon">
            <LockKeyhole size={26} />
          </div>
          <h1>News Admin</h1>
          <p>Artikel erstellen, bearbeiten und veröffentlichen.</p>
          <input
            type="password"
            value={password}
            onChange={(event) => setPassword(event.target.value)}
            placeholder="Admin Passwort"
            autoFocus
          />
          {authError && <div className="notice error">{authError}</div>}
          <button className="primary-button" type="submit">
            <LockKeyhole size={17} />
            Einloggen
          </button>
          <button className="text-button" type="button" onClick={() => navigate('/')}>
            Zurück zur Seite
          </button>
        </form>
      </main>
    )
  }

  return (
    <main className="admin-page">
      <aside className="admin-sidebar">
        <div className="admin-sidebar-top">
          <div>
            <span className="section-kicker">Admin</span>
            <h1>Artikel</h1>
          </div>
          <button type="button" title="Ausloggen" onClick={handleLogout}>
            <LogOut size={18} />
          </button>
        </div>

        <button className="primary-button" type="button" onClick={startNewArticle}>
          <Plus size={17} />
          Neuer Artikel
        </button>

        <div className="admin-article-list">
          {sortArticles(articles).map((article) => (
            <button
              type="button"
              className={article.id === activeId ? 'active' : ''}
              key={article.id}
              onClick={() => selectArticle(article)}
            >
              <span>{article.published ? <Eye size={15} /> : <EyeOff size={15} />}</span>
              <strong>{article.title}</strong>
              <small>{formatDate(article.date)}</small>
            </button>
          ))}
        </div>
      </aside>

      <section className="admin-editor">
        <div className="admin-editor-header">
          <div>
            <span className="section-kicker">Editor</span>
            <h2>{draft.title || 'Neuer Artikel'}</h2>
          </div>
          <div className="admin-actions">
            <button type="button" onClick={() => navigate(`/artikel/${draft.slug}`)} title="Vorschau">
              <Eye size={17} />
              Vorschau
            </button>
            <button className="primary-button" type="button" onClick={handleSave} disabled={saving}>
              <Save size={17} />
              {saving ? 'Speichert...' : 'Speichern'}
            </button>
          </div>
        </div>

        {status && (
          <div className={`notice ${status.includes('fehl') || status.includes('erforderlich') ? 'error' : 'success'}`}>
            {status.includes('gespeichert') || status.includes('entsperrt') ? <CheckCircle2 size={16} /> : null}
            {status}
          </div>
        )}

        <div className="editor-grid">
          <label>
            Titel
            <input value={draft.title} onChange={(event) => updateDraft('title', event.target.value)} />
          </label>
          <label>
            URL-Slug
            <input value={draft.slug} onChange={(event) => updateDraft('slug', slugify(event.target.value))} />
          </label>
          <label>
            Kategorie
            <input value={draft.category} onChange={(event) => updateDraft('category', event.target.value)} />
          </label>
          <label>
            Datum
            <input type="date" value={draft.date} onChange={(event) => updateDraft('date', event.target.value)} />
          </label>
          <label>
            Autor
            <input value={draft.author} onChange={(event) => updateDraft('author', event.target.value)} />
          </label>
          <label>
            Bild URL
            <input value={draft.image} onChange={(event) => updateDraft('image', event.target.value)} />
          </label>
          <label className="wide">
            Bildbeschreibung
            <input value={draft.imageAlt} onChange={(event) => updateDraft('imageAlt', event.target.value)} />
          </label>
          <label className="wide">
            Kurztext
            <textarea
              rows={3}
              value={draft.excerpt}
              onChange={(event) => updateDraft('excerpt', event.target.value)}
            />
          </label>
          <label className="wide">
            Artikeltext
            <textarea
              rows={14}
              value={draft.bodyText}
              onChange={(event) => updateDraft('bodyText', event.target.value)}
            />
          </label>
        </div>

        <div className="editor-footer">
          <label className="publish-toggle">
            <input
              type="checkbox"
              checked={draft.published}
              onChange={(event) => updateDraft('published', event.target.checked)}
            />
            <span>{draft.published ? 'Veröffentlicht' : 'Entwurf'}</span>
          </label>

          <button className="danger-button" type="button" onClick={() => handleDelete(draft.id)} disabled={saving}>
            <Trash2 size={17} />
            Löschen
          </button>
        </div>
      </section>
    </main>
  )
}

function articleToDraft(article) {
  return {
    ...normalizeArticle(article),
    bodyText: blocksToText(article.body || []),
  }
}

export default App
