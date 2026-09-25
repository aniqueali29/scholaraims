/**
 * Global Browser Console and Network Error Monitoring Helper
 * Captures uncaught JS errors, console.error calls, failed assets (404/500), and CSP blocks.
 */

class ErrorMonitor {
  constructor(page) {
    this.page = page;
    this.consoleErrors = [];
    this.networkErrors = [];
    this.pageErrors = [];
    this.allowedConsolePatterns = [
      /favicon\.ico/i,
      /Turnstile/i, // If Cloudflare Turnstile script is optional/disabled
    ];
    this.ignoredUrlPatterns = [];
    this._attach();
  }

  _attach() {
    // 1. Console message listener
    this.page.on('console', (msg) => {
      if (msg.type() === 'error') {
        const text = msg.text();
        const isAllowed = this.allowedConsolePatterns.some(pattern => pattern.test(text));
        if (!isAllowed) {
          this.consoleErrors.push({
            text,
            location: msg.location(),
            timestamp: new Date().toISOString(),
            url: this.page.url()
          });
        }
      }
    });

    // 2. Uncaught JS runtime errors / exceptions
    this.page.on('pageerror', (err) => {
      this.pageErrors.push({
        message: err.message,
        stack: err.stack,
        timestamp: new Date().toISOString(),
        url: this.page.url()
      });
    });

    // 3. Network response monitoring (404, 500+, CSP blocks)
    this.page.on('response', (response) => {
      const status = response.status();
      const url = response.url();

      const isIgnored = this.ignoredUrlPatterns.some(pattern => pattern.test(url));
      if (isIgnored) return;

      // Fail for 404 Not Found, 500 Internal Server Error, etc.
      if (status >= 400 && status !== 304) {
        // Allow expected intentional security probe responses when configured
        this.networkErrors.push({
          url,
          status,
          statusText: response.statusText(),
          timestamp: new Date().toISOString(),
          pageUrl: this.page.url()
        });
      }
    });

    // 4. Request failed (network drops, CSP blocked)
    this.page.on('requestfailed', (request) => {
      const url = request.url();
      const isIgnored = this.ignoredUrlPatterns.some(pattern => pattern.test(url));
      if (isIgnored) return;

      const failure = request.failure()?.errorText || 'Unknown network failure';
      // Expected when SPA navigation supersedes an in-flight module request.
      if (failure === 'net::ERR_ABORTED') return;

      this.networkErrors.push({
        url,
        failure,
        timestamp: new Date().toISOString(),
        pageUrl: this.page.url()
      });
    });
  }

  ignoreUrls(...patterns) {
    this.ignoredUrlPatterns.push(...patterns);
  }

  allowConsole(...patterns) {
    this.allowedConsolePatterns.push(...patterns);
  }

  clear() {
    this.consoleErrors = [];
    this.networkErrors = [];
    this.pageErrors = [];
  }

  hasErrors() {
    return this.consoleErrors.length > 0 || this.pageErrors.length > 0 || this.networkErrors.length > 0;
  }

  getSummary() {
    return {
      consoleErrors: this.consoleErrors,
      pageErrors: this.pageErrors,
      networkErrors: this.networkErrors,
      totalCount: this.consoleErrors.length + this.pageErrors.length + this.networkErrors.length
    };
  }

  assertNoErrors(stepName = 'Current Step') {
    if (this.hasErrors()) {
      const details = [];
      if (this.pageErrors.length > 0) {
        details.push('PAGE ERRORS:\n' + this.pageErrors.map(e => ` - [${e.url}] ${e.message}`).join('\n'));
      }
      if (this.consoleErrors.length > 0) {
        details.push('CONSOLE ERRORS:\n' + this.consoleErrors.map(e => ` - [${e.url}] ${e.text}`).join('\n'));
      }
      if (this.networkErrors.length > 0) {
        details.push('NETWORK ERRORS:\n' + this.networkErrors.map(e => ` - [${e.pageUrl}] ${e.url} (Status: ${e.status || e.failure})`).join('\n'));
      }

      throw new Error(`[${stepName}] Browser errors detected during test execution:\n${details.join('\n\n')}`);
    }
  }
}

module.exports = { ErrorMonitor };
