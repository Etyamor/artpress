/**
 * WebMCP – read-only tools for in-browser AI agents.
 *
 * Registers tools with document.modelContext (W3C WebMCP draft, Chrome behind a flag /
 * origin trial). Data comes from the `artpress/v1` REST routes in inc/webmcp.php.
 * Does nothing unless the browser supports the API and the theme setting is on
 * (window.artpressWebMcp is only localized then).
 *
 * Tools return plain objects (the browser JSON-serializes them). Failures are returned as
 * `{ error }` instead of thrown, so the agent sees the reason rather than a generic
 * "tool rejected".
 */

type ToolInput = Record<string, unknown>;

interface ToolError {
  error: string;
}

const settings = window.artpressWebMcp;
// Current drafts use document.modelContext; earlier Chrome builds used navigator.modelContext.
const modelContext = document.modelContext ?? navigator.modelContext;

const READ_ONLY: WebMcpToolAnnotations = { readOnlyHint: true };

const LIMIT_SCHEMA = {
  type: 'integer',
  minimum: 1,
  maximum: 20,
  description: 'Maximum number of articles to return (1–20).',
};

const DATE_PATTERN = '^\\d{4}-\\d{2}-\\d{2}$';

const str = (value: unknown): string => (typeof value === 'string' ? value.trim() : '');

const int = (value: unknown): number => {
  const n = typeof value === 'number' ? value : Number.parseInt(String(value ?? ''), 10);
  return Number.isFinite(n) ? Math.trunc(n) : 0;
};

/** GET a route under artpress/v1 with the non-empty params. */
async function api<T>(path: string, params: Record<string, string | number>, signal?: AbortSignal): Promise<T | ToolError> {
  if (!settings) return { error: 'WebMCP is not configured.' };

  const url = new URL(path, settings.restUrl);
  for (const [key, value] of Object.entries(params)) {
    if (value !== '' && value !== 0) url.searchParams.set(key, String(value));
  }

  try {
    const res = await fetch(url, { signal, credentials: 'omit', headers: { Accept: 'application/json' } });
    const json: unknown = await res.json();
    if (!res.ok) {
      const message = (json as { message?: unknown } | null)?.message;
      return { error: typeof message === 'string' ? message : `Request failed (${res.status}).` };
    }
    return json as T;
  } catch (e) {
    if (signal?.aborted) throw e;
    return { error: 'Could not reach the site.' };
  }
}

/**
 * Post the reader is looking at. With Infinite Article several posts are stacked on the
 * page; use the same rule as the URL tracking in infinite-article.ts (last article whose
 * top has passed 30% of the viewport).
 */
function currentPostId(): number {
  let active: HTMLElement | null = null;
  for (const article of document.querySelectorAll<HTMLElement>('.infinite-article')) {
    if (article.getBoundingClientRect().top <= window.innerHeight * 0.3) active = article;
  }
  return int(active?.dataset.postId) || int(settings?.postId);
}

/** Accept only URLs on this site; returns '' otherwise. */
function sameOriginUrl(value: string): string {
  try {
    const url = new URL(value, window.location.href);
    return url.origin === window.location.origin ? url.href : '';
  } catch {
    return '';
  }
}

function buildTools(): WebMcpTool[] {
  const tools: WebMcpTool[] = [
    {
      name: 'search_articles',
      title: 'Search articles',
      description:
        'Full-text search of articles published on this news site. Returns matching articles (newest first) ' +
        'with id, title, url, publish date, categories, excerpt and reading time. ' +
        'Use get_article with an id to read the full text.',
      inputSchema: {
        type: 'object',
        properties: {
          query: { type: 'string', description: 'Search keywords.' },
          category: { type: 'string', description: 'Optional category slug (see list_categories).' },
          after: { type: 'string', pattern: DATE_PATTERN, description: 'Only articles published on or after this date (YYYY-MM-DD).' },
          before: { type: 'string', pattern: DATE_PATTERN, description: 'Only articles published on or before this date (YYYY-MM-DD).' },
          limit: LIMIT_SCHEMA,
        },
        required: ['query'],
      },
      annotations: READ_ONLY,
      execute: async (input: ToolInput, { signal }) => {
        const query = str(input.query);
        if (!query) return { error: 'query is required.' };
        return api('articles', {
          search: query,
          category: str(input.category),
          after: str(input.after),
          before: str(input.before),
          limit: int(input.limit),
        }, signal);
      },
    },
    {
      name: 'get_latest_articles',
      title: 'Latest articles',
      description:
        'Most recently published articles on this news site, optionally limited to one category or tag. ' +
        'Use it for "what\'s new" / "latest news" questions.',
      inputSchema: {
        type: 'object',
        properties: {
          category: { type: 'string', description: 'Optional category slug (see list_categories).' },
          tag: { type: 'string', description: 'Optional tag slug.' },
          limit: LIMIT_SCHEMA,
        },
      },
      annotations: READ_ONLY,
      execute: async (input: ToolInput, { signal }) =>
        api('articles', { category: str(input.category), tag: str(input.tag), limit: int(input.limit) }, signal),
    },
    {
      name: 'list_categories',
      title: 'List categories',
      description: 'Sections/categories of this news site with their slug, number of articles and url, largest first.',
      inputSchema: { type: 'object', properties: {} },
      annotations: READ_ONLY,
      execute: async (_input: ToolInput, { signal }) => api('categories', {}, signal),
    },
    {
      name: 'get_article',
      title: 'Read an article',
      description:
        'Full text and metadata (author, publish/updated dates, categories, tags, reading time) of one article ' +
        'on this site, by id or by its url.',
      inputSchema: {
        type: 'object',
        properties: {
          id: { type: 'integer', description: 'Article id from another tool.' },
          url: { type: 'string', description: 'Article url on this site.' },
        },
      },
      annotations: READ_ONLY,
      execute: async (input: ToolInput, { signal }) => {
        const id = int(input.id);
        const url = id ? '' : sameOriginUrl(str(input.url));
        if (!id && !url) return { error: 'Provide an article id or a url on this site.' };
        return api('article', { id, url }, signal);
      },
    },
  ];

  // Tools about "this article" only make sense on a single post.
  if (int(settings?.postId)) {
    tools.push(
      {
        name: 'get_current_article',
        title: 'Read the current article',
        description:
          'Full text and metadata of the article the user is currently reading on this page ' +
          '(author, publish/updated dates, categories, tags, reading time). Use it to summarize or answer questions about it.',
        inputSchema: { type: 'object', properties: {} },
        annotations: READ_ONLY,
        execute: async (_input: ToolInput, { signal }) => api('article', { id: currentPostId() }, signal),
      },
      {
        name: 'get_related_articles',
        title: 'Related articles',
        description: 'Articles from the same category as the current article (or the article with the given id).',
        inputSchema: {
          type: 'object',
          properties: {
            id: { type: 'integer', description: 'Optional article id; defaults to the article being read.' },
            limit: { ...LIMIT_SCHEMA, description: 'Maximum number of articles (1–20, default 3).' },
          },
        },
        annotations: READ_ONLY,
        execute: async (input: ToolInput, { signal }) =>
          api('related', { id: int(input.id) || currentPostId(), limit: int(input.limit) }, signal),
      },
    );
  }

  return tools;
}

if (settings && modelContext && typeof modelContext.registerTool === 'function') {
  for (const tool of buildTools()) {
    modelContext.registerTool(tool).catch((e: unknown) => {
      console.warn(`[artpress] WebMCP: could not register ${tool.name}`, e);
    });
  }
}
