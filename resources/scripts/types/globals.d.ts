/**
 * Globals provided by WordPress (wp_localize_script) and third-party scripts.
 */

export {};

declare global {
  /** Localized in inc/assets.php only on single posts with Infinite Article enabled. */
  interface ArtpressInfiniteSettings {
    limit: number | string;
  }

  /** Localized in inc/assets.php when the WebMCP setting is on (wp_localize_script stringifies scalars). */
  interface ArtpressWebMcpSettings {
    restUrl: string;
    postId: number | string;
  }

  /** Minimal subset of the WebMCP draft (document.modelContext). */
  interface WebMcpToolAnnotations {
    readOnlyHint?: boolean;
    untrustedContentHint?: boolean;
    consequentialHint?: boolean;
  }

  interface WebMcpTool {
    name: string;
    title?: string;
    description: string;
    inputSchema?: object;
    annotations?: WebMcpToolAnnotations;
    execute: (input: Record<string, unknown>, options: { signal?: AbortSignal }) => Promise<unknown>;
  }

  interface WebMcpModelContext {
    registerTool(tool: WebMcpTool, options?: { signal?: AbortSignal }): Promise<void>;
  }

  /** Declarative WebMCP additions (only in supporting browsers). */
  interface SubmitEvent {
    /** True when an AI agent invoked the form's tool. */
    readonly agentInvoked?: boolean;
    /** Hand the agent the tool result; call after preventDefault(). */
    respondWith?: (result: Promise<unknown>) => void;
  }

  interface Document {
    /** Present only in browsers implementing WebMCP. */
    readonly modelContext?: WebMcpModelContext;
  }

  interface Navigator {
    /** Older WebMCP builds exposed the API here. */
    readonly modelContext?: WebMcpModelContext;
  }

  /** AdSense queue: a plain array until adsbygoogle.js replaces it with a live object. */
  interface AdsByGoogleQueue {
    push(...items: unknown[]): unknown;
    length?: number;
  }

  /** Advanced Ads consent handling (only present when that plugin is active). */
  interface AdvancedAdsPrivacy {
    state?: string;
    decode_ad?: (script: HTMLScriptElement) => void;
  }

  interface Window {
    artpressInfinite?: ArtpressInfiniteSettings;
    artpressWebMcp?: ArtpressWebMcpSettings;
    adsbygoogle?: AdsByGoogleQueue;
    advads?: { privacy?: AdvancedAdsPrivacy };
  }

  interface DocumentEventMap {
    'artpress:article-loaded': CustomEvent<ArticleLoadedDetail>;
  }

  interface ArticleLoadedDetail {
    article: HTMLElement;
    postId: number;
  }
}
