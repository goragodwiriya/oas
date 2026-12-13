/**
 * SocialLoginComponent - Now.js Component for Social Authentication
 * Handles Telegram, Facebook, Google, and LINE social login flows
 *
 * @component SocialLoginComponent
 * @requires HttpClient - For secure API requests with CSRF protection
 * @requires AuthManager - For user authentication state
 * @requires NotificationManager - For user feedback
 * @requires RouterManager - For SPA navigation
 */
const SocialLoginComponent = {
  /**
   * Default configuration
   */
  config: {
    // API endpoint
    endpoint: '../api/index/social',

    // SDK URLs
    sdkUrls: {
      telegram: null, // Telegram uses its login iframe, no SDK (telegram-widget.js needs eval)
      facebook: 'https://connect.facebook.net/th_TH/sdk.js',
      google: 'https://accounts.google.com/gsi/client',
      line: null // LINE uses OAuth redirect, no SDK
    },

    // Facebook SDK config
    facebook: {
      version: 'v24.0',
      scope: 'public_profile'
    },

    // LINE OAuth config
    line: {
      authUrl: 'https://access.line.me/oauth2/v2.1/authorize',
      callbackPath: '/line/callback.php',
      scope: 'profile openid email',
      // Name of the cookie line/callback.php compares with the nonce in state
      stateCookie: 'line_login_state'
    },

    // Redirect after authentication
    redirectDelay: 500
  },

  /**
   * Component state
   */
  state: {
    instances: new Map(),
    sdkLoaded: {
      telegram: false,
      facebook: false,
      google: false
    },
    initialized: false
  },

  /**
   * Google OAuth client id as in Google Console (with or without .apps.googleusercontent.com).
   */
  normalizeGoogleClientId(raw) {
    const s = String(raw || '').trim();
    if (!s) {
      return '';
    }
    const suf = '.apps.googleusercontent.com';
    const lower = s.toLowerCase();
    if (lower.endsWith(suf)) {
      return s;
    }
    return s + suf;
  },

  /**
   * Validate the per-provider value carried in data-username. Anything that
   * cannot possibly work for that provider (e.g. a Facebook *page URL* typed
   * into the App ID field) is treated as "not configured" so the button is
   * hidden instead of loading an SDK with garbage and throwing on click.
   * @param {string} provider
   * @param {string} raw
   * @returns {string} normalized value, or '' when the provider is not usable
   */
  normalizeProviderConfig(provider, raw) {
    const s = String(raw || '').trim();
    if (!s) {
      return '';
    }
    switch (provider) {
      case 'facebook':
        // Facebook App IDs are numeric only
        return /^\d+$/.test(s) ? s : '';
      case 'google':
        return this.normalizeGoogleClientId(s);
      case 'line':
        return /^\d+$/.test(s) ? s : '';
      case 'telegram':
        return s.replace(/^@/, '');
      default:
        return s;
    }
  },

  /**
   * Initialize component
   * @param {Object} options - Configuration options
   * @returns {SocialLoginComponent}
   */
  async init(options = {}) {
    if (this.state.initialized) {
      return this;
    }

    // Merge config
    this.config = {...this.config, ...options};

    // Initialize HttpClient if not exists
    if (!window.http) {
      window.http = new HttpClient({
        throwOnError: false,
        security: {
          csrf: {enabled: true}
        }
      });
    }

    // Auto-discover provider elements
    this.discoverProviders();

    // Coming back from a LINE login that did not sign the user in
    this.showRedirectResult();

    // Listen for SPA route changes
    EventManager.on('route:changed', () => {
      setTimeout(() => this.refresh(), 1000);
    });

    EventManager.on('form:data:set', () => {
      if (typeof document === 'undefined') {
        return;
      }
      if (document.querySelector('[data-social-provider]')) {
        setTimeout(() => this.refresh(), 0);
      }
    });

    this.state.initialized = true;
    return this;
  },

  /**
   * Discover and initialize provider elements
   */
  discoverProviders() {
    document.querySelectorAll('[data-social-provider]').forEach(element => {
      if (!element.dataset.componentId) {
        this.create(element);
      }
    });
  },

  /**
   * Create instance for a provider element
   * @param {HTMLElement} element - Provider container element
   * @param {Object} options - Instance options
   * @returns {Object|null} Instance object or null
   */
  create(element, options = {}) {
    const provider = String(element.dataset.socialProvider || '').toLowerCase();
    const config = this.normalizeProviderConfig(provider, element.dataset.username);

    // No/invalid config = hide element
    if (!config) {
      element.style.display = 'none';
      return null;
    }

    // Check if instance already exists
    const existingId = element.dataset.componentId;
    if (existingId && this.state.instances.has(existingId)) {
      return this.state.instances.get(existingId);
    }

    // Create new instance
    const instance = {
      id: `social_${provider}_${Date.now()}_${Math.random().toString(36).substr(2, 9)}`,
      element,
      provider,
      config,
      options: {...this.config, ...options},
      isActive: false,
      handlers: {}
    };

    // Initialize provider-specific setup
    this.initProvider(instance);

    // Store instance
    this.state.instances.set(instance.id, instance);
    element.dataset.componentId = instance.id;

    // Add instance reference to element for easy access
    element.socialLoginInstance = instance;

    return instance;
  },

  /**
   * Initialize provider based on type
   * @param {Object} instance - Provider instance
   */
  initProvider(instance) {
    switch (instance.provider) {
      case 'telegram':
        this.initTelegramProvider(instance);
        break;
      case 'facebook':
        this.initFacebookProvider(instance);
        break;
      case 'google':
        this.initGoogleProvider(instance);
        break;
      case 'line':
        this.initLineProvider(instance);
        break;
      default:
        console.warn('[SocialLogin] Unknown provider:', instance.provider);
    }
  },

  /**
   * Refresh - re-discover providers after route change
   */
  refresh() {
    this.discoverProviders();
  },

  /**
   * Destroy instance
   * @param {Object} instance - Instance to destroy
   */
  destroy(instance) {
    if (!instance) return;

    // Cleanup event listeners
    if (instance.handlers.click) {
      instance.element.removeEventListener('click', instance.handlers.click);
    }

    // Remove from instances map
    this.state.instances.delete(instance.id);
    delete instance.element.dataset.componentId;
    delete instance.element.socialLoginInstance;
  },

  // ========== TELEGRAM PROVIDER ==========

  /**
   * Initialize Telegram widget
   *
   * The button is Telegram's own iframe (oauth.telegram.org/embed/<bot>) built here instead of
   * loading telegram-widget.js: that script turns data-onauth into a function with eval(), which a
   * Content-Security-Policy without 'unsafe-eval' blocks, so the button never answered. The iframe
   * reports the signed-in user through postMessage ({event: 'auth_user', auth_data}) and the same
   * data goes to api/index/social, where the hash is checked against the bot token.
   * Browsers that cannot use the popup come back with #tgAuthResult=<base64 JSON> instead.
   */
  initTelegramProvider(instance) {
    const {element, config} = instance;

    // Coming back from Telegram's full-page sign-in
    const returned = this.telegramAuthResult();
    if (returned) {
      this.handleTelegramAuth(returned);
    }

    // Check if widget already rendered
    if (element.querySelector('iframe.telegram-login-frame')) {
      element.style.display = '';
      return;
    }

    this.renderTelegramWidget(element, config);
  },

  /** Telegram widget origin (postMessage is accepted from here only) */
  telegramOrigin: 'https://oauth.telegram.org',

  /**
   * Render Telegram login iframe
   */
  renderTelegramWidget(container, botUsername) {
    container.innerHTML = '';
    if (!/^[A-Za-z0-9_]{3,64}$/.test(botUsername)) {
      container.style.display = 'none';
      return;
    }

    const origin = this.telegramOrigin;
    const params = new URLSearchParams({
      origin: location.origin,
      return_to: location.href,
      size: 'large',
      request_access: 'write'
    });
    const iframe = document.createElement('iframe');
    iframe.className = 'telegram-login-frame';
    iframe.src = `${origin}/embed/${encodeURIComponent(botUsername)}?${params}`;
    iframe.width = '238';
    iframe.height = '40';
    iframe.title = 'Telegram Login';
    iframe.setAttribute('frameborder', '0');
    iframe.setAttribute('scrolling', 'no');
    iframe.style.cssText = 'border:none;overflow:hidden;background:transparent';

    container.appendChild(iframe);
    container.style.display = '';

    // One listener for every Telegram button on the page
    if (!this.telegramListener) {
      this.telegramListener = (event) => this.onTelegramMessage(event);
      window.addEventListener('message', this.telegramListener);
    }
  },

  /**
   * Messages from the Telegram iframe: size, ready handshake and the signed-in user
   */
  onTelegramMessage(event) {
    if (event.origin !== this.telegramOrigin) return;
    const iframe = [...document.querySelectorAll('iframe.telegram-login-frame')].find((f) => f.contentWindow === event.source);
    if (!iframe) return;
    let data = {};
    try {
      data = typeof event.data === 'string' ? JSON.parse(event.data) : (event.data || {});
    } catch (e) {
      return;
    }
    if (data.event === 'resize') {
      if (data.height) iframe.style.height = `${data.height}px`;
      if (data.width) iframe.style.width = `${data.width}px`;
    } else if (data.event === 'ready') {
      const origin = this.telegramOrigin;
      const post = (name, extra) => iframe.contentWindow.postMessage(JSON.stringify({...extra, event: name}), origin);
      post('visible', {frame: iframe.id || 'telegram-login'});
      post('focus', {has_focus: document.hasFocus()});
    } else if (data.event === 'auth_user' && data.auth_data) {
      this.handleTelegramAuth(data.auth_data);
    }
  },

  /**
   * #tgAuthResult=<base64url JSON> left by Telegram's full-page sign-in (removed from the address)
   */
  telegramAuthResult() {
    const match = location.hash.match(/[#?&]tgAuthResult=([A-Za-z0-9\-_=]*)$/);
    if (!match) return null;
    history.replaceState(history.state, '', location.href.replace(/[#?&]tgAuthResult=[A-Za-z0-9\-_=]*$/, ''));
    try {
      let data = match[1].replace(/-/g, '+').replace(/_/g, '/');
      while (data.length % 4) data += '=';
      return JSON.parse(atob(data));
    } catch (e) {
      return null;
    }
  },

  /**
   * Handle Telegram authentication callback
   */
  async handleTelegramAuth(user) {
    try {
      const response = await this.sendAuthRequest(
        {
          provider: 'telegram',
          id: user.id,
          first_name: user.first_name || '',
          last_name: user.last_name || '',
          username: user.username || '',
          photo_url: user.photo_url || '',
          auth_date: user.auth_date,
          hash: user.hash
        }
      );

      if (response.success) {
        await this.handleAuthSuccess(response.data.data);
      } else {
        throw new Error(response.data.message || 'Authentication failed');
      }
    } catch (error) {
      this.handleAuthError(error);
    }
  },

  // ========== FACEBOOK PROVIDER ==========

  /**
   * Initialize Facebook provider
   */
  initFacebookProvider(instance) {
    const {element, config} = instance;

    // Load Facebook SDK if not loaded
    if (!this.state.sdkLoaded.facebook) {
      this.loadFacebookSDK(config);
    }

    // Show button
    if (element.tagName === 'BUTTON') {
      element.style.display = '';

      // Bind click handler
      const clickHandler = () => this.handleFacebookLogin(instance);
      element.addEventListener('click', clickHandler);
      instance.handlers.click = clickHandler;
    }
  },

  /**
   * Load Facebook SDK
   */
  loadFacebookSDK(appId) {
    if (document.getElementById('facebook-jssdk')) {
      return;
    }

    window.fbAsyncInit = () => {
      FB.init({
        appId: appId,
        cookie: true,
        status: true,
        xfbml: true,
        version: this.config.facebook.version
      });
      this.state.sdkLoaded.facebook = true;
    };

    const script = document.createElement('script');
    script.id = 'facebook-jssdk';
    script.async = true;
    script.src = this.config.sdkUrls.facebook;
    document.head.appendChild(script);
  },

  /**
   * Handle Facebook login
   */
  handleFacebookLogin(instance) {
    if (!window.FB) {
      NotificationManager.error('Facebook SDK not loaded. Please refresh the page.');
      return;
    }

    // FB.login() type-checks its callback and rejects an AsyncFunction
    // ("Expression is of type asyncfunction, not function"), so hand it a
    // plain function and do the async work inside.
    FB.login((response) => {
      const accessToken = response?.authResponse?.accessToken;
      if (!accessToken) {
        return;
      }
      this.completeFacebookLogin(accessToken, instance);
    }, {scope: this.config.facebook.scope});
  },

  /**
   * Exchange a Facebook access token for a GCMS session
   * @param {string} accessToken
   * @param {Object} instance
   */
  async completeFacebookLogin(accessToken, instance) {
    try {
      const authResponse = await this.sendAuthRequest({
        provider: 'facebook',
        access_token: accessToken
      });

      if (authResponse.success) {
        await this.handleAuthSuccess(authResponse.data.data);
      } else {
        throw new Error(authResponse.data.message || 'Authentication failed');
      }
    } catch (error) {
      this.handleAuthError(error, instance);
    }
  },

  // ========== GOOGLE PROVIDER ==========

  /**
   * Initialize Google provider
   */
  initGoogleProvider(instance) {
    const {element, config} = instance;

    // Load Google SDK if not loaded
    if (!this.state.sdkLoaded.google) {
      this.loadGoogleSDK(config, element);
    } else {
      // SDK already loaded (from previous page), render button immediately
      this.initGoogleButton(config, element);
    }
  },

  /**
   * Load Google Identity Services SDK
   */
  loadGoogleSDK(clientId, container) {
    if (document.getElementById('google-gsi')) {
      return;
    }

    const script = document.createElement('script');
    script.id = 'google-gsi';
    script.async = true;
    script.src = this.config.sdkUrls.google;
    script.onload = () => {
      this.state.sdkLoaded.google = true;
      this.initGoogleButton(clientId, container);
    };
    document.head.appendChild(script);
  },

  /**
   * Initialize Google Sign-In button
   */
  initGoogleButton(clientId, container) {
    if (!window.google) {
      console.error('[Google] SDK not loaded');
      return;
    }

    const cid = this.normalizeGoogleClientId(clientId);
    if (!cid) {
      console.warn('[Google] Missing client ID');
      return;
    }

    google.accounts.id.initialize({
      client_id: cid,
      callback: (response) => this.handleGoogleAuth(response)
    });

    google.accounts.id.renderButton(container, {
      theme: 'outline',
      size: 'large',
      width: container.offsetWidth || 300
    });

    container.style.display = '';
  },

  /**
   * Handle Google authentication
   */
  async handleGoogleAuth(response) {
    try {
      const authResponse = await this.sendAuthRequest(
        {
          provider: 'google',
          access_token: response.credential
        }
      );

      if (authResponse.success) {
        await this.handleAuthSuccess(authResponse.data.data);
      } else {
        throw new Error(authResponse.data.message || 'Authentication failed');
      }
    } catch (error) {
      this.handleAuthError(error);
    }
  },

  // ========== LINE PROVIDER ==========

  /**
   * Initialize LINE provider
   */
  initLineProvider(instance) {
    const {element} = instance;

    if (element.tagName === 'BUTTON') {
      element.style.display = '';

      const clickHandler = () => this.handleLineLogin(instance);
      element.addEventListener('click', clickHandler);
      instance.handlers.click = clickHandler;
    }
  },

  /**
   * Handle LINE OAuth redirect
   */
  handleLineLogin(instance) {
    const {config} = instance;

    try {
      // Get intended redirect URL
      const intendedUrlInput = document.querySelector('[name=intended_url]');
      const intendedPath = intendedUrlInput?.value || '/';

      // Convert to absolute URL
      const currentUrl = new URL(window.location.href);
      const basePath = currentUrl.pathname.substring(0, currentUrl.pathname.lastIndexOf('/') + 1);
      const baseUrl = `${currentUrl.protocol}//${currentUrl.host}${basePath}`;

      const relativePath = intendedPath.startsWith('/') ? intendedPath.substring(1) : intendedPath;
      const redirectAfterLogin = new URL(relativePath, baseUrl).href;

      // Build callback URL - the same one the server sends to LINE when it exchanges the code
      // (WEB_URL + line/callback.php), on the host the visitor is on: the two must match exactly,
      // and the login cookie the callback sets is only sent back to that host
      const callbackUrl = typeof WEB_URL !== 'undefined'
        ? new URL(this.config.line.callbackPath.replace(/^\//, ''), WEB_URL).href
        : new URL(this.config.line.callbackPath, baseUrl).href;

      // state ties the answer to this browser: line/callback.php takes a code only when the
      // nonce in state equals the line_login_state cookie set here. Without it, a link to the
      // callback carrying someone else's code signed the visitor into that person's account.
      // The same nonce goes into the ID token (OpenID nonce) and is checked again there.
      const nonce = this.randomToken();
      const secure = window.location.protocol === 'https:' ? '; Secure' : '';
      document.cookie = `${this.config.line.stateCookie}=${nonce}; Max-Age=600; path=/; SameSite=Lax${secure}`;

      // Build LINE OAuth URL
      const params = new URLSearchParams({
        response_type: 'code',
        client_id: config,
        redirect_uri: callbackUrl,
        state: `${nonce}.${btoa(redirectAfterLogin)}`,
        scope: this.config.line.scope,
        nonce,
        openExternalBrowser: '1'
      });

      const lineAuthUrl = `${this.config.line.authUrl}?${params.toString()}`;

      // Redirect to LINE (page will unload, no need to re-enable button)
      window.location.href = lineAuthUrl;
    } catch (error) {
      NotificationManager.error(error.message || 'LINE login failed');
    }
  },

  /**
   * 32 hex characters from the browser's cryptographic random source
   * @returns {string}
   */
  randomToken() {
    const bytes = new Uint8Array(16);
    window.crypto.getRandomValues(bytes);
    return Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
  },

  /**
   * Show why a LINE login did not sign the user in.
   * LINE returns to line/callback.php, which can only redirect, so it leaves a reason
   * code in the short-lived `social_login` cookie (Index\Linecallback\Controller::setResultCookie()).
   * Only the code travels; the text is chosen here.
   */
  showRedirectResult() {
    const match = document.cookie.match(/(?:^|;\s*)social_login=([a-z]+)/);
    if (!match) {
      return;
    }
    document.cookie = 'social_login=; Max-Age=0; path=/';

    const results = {
      pending: ['info', 'The message has been sent to the admin successfully. Please wait a moment for the admin to approve the registration. You can log back in later if approved.'],
      inactive: ['error', 'Your account is not active'],
      exists: ['error', 'An account with this email already exists. Please use email login.'],
      disabled: ['error', 'This feature is currently disabled'],
      failed: ['error', 'LINE login failed']
    };
    const [type, message] = results[match[1]] || results.failed;
    NotificationManager[type](message);
  },

  // ========== SHARED UTILITIES ==========

  /**
   * Send authentication request to backend
   * @param {Object} data - Authentication data
   * @returns {Promise<Object>} Response data
   */
  async sendAuthRequest(data) {
    // Add intended_url automatically
    const intendedUrl = document.querySelector('[name=intended_url]')?.value || '/';

    return await http.post(this.config.endpoint, {
      ...data,
      intended_url: intendedUrl
    });
  },

  /**
   * Handle successful authentication
   * @param {Object} data - Response data containing user and actions
   */
  async handleAuthSuccess(data) {
    // Set authenticated user — no user means a new account waiting for approval: not signed in
    if (data.user) {
      await AuthManager.setAuthenticatedUser({
        ...data
      });
    }

    // Process response
    await ResponseHandler.process({
      success: true,
      ...data
    });
  },

  /**
   * Handle authentication error
   * @param {Error} error - Error object
   * @param {Object} instance - Provider instance (optional)
   */
  handleAuthError(error, instance = null) {
    NotificationManager.error(error.message || 'Authentication failed');
  }
};

// Auto-initialize when DOM ready
if (document.readyState === 'loading') {
  document.addEventListener('DOMContentLoaded', () => {
    SocialLoginComponent.init();
  }, {once: true});
} else {
  SocialLoginComponent.init();
}
