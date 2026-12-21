/**
 * Authentication and Session Management Helper for ScholarAIMS
 */

const { expect } = require('@playwright/test');
const crypto = require('crypto');

function generateTotp(secret) {
  const alphabet = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
  const clean = secret.toUpperCase().replace(/[^A-Z2-7]/g, '');
  let bits = '';
  for (const char of clean) bits += alphabet.indexOf(char).toString(2).padStart(5, '0');
  const key = Buffer.from((bits.match(/.{8}/g) || []).map(byte => parseInt(byte, 2)));
  const counter = Buffer.alloc(8);
  counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
  const digest = crypto.createHmac('sha1', key).update(counter).digest();
  const offset = digest[digest.length - 1] & 0x0f;
  const value = (digest.readUInt32BE(offset) & 0x7fffffff) % 1000000;
  return value.toString().padStart(6, '0');
}

class AuthHelper {
  constructor(page) {
    this.page = page;
  }

  /**
   * Solves the built-in arithmetic Math CAPTCHA
   */
  async solveMathCaptcha() {
    // If Turnstile is active, it won't use math CAPTCHA
    const captchaInput = this.page.locator('#captcha, #captchaInput, input[name="captcha_answer"]');
    const isCaptchaPresent = await captchaInput.first().isVisible().catch(() => false);
    if (!isCaptchaPresent) {
      return null;
    }

    await this.page.waitForSelector('#captcha-img, #captchaImg, img[src*="captcha_gen.php"]', { state: 'visible', timeout: 5000 }).catch(() => {});
    await this.page.evaluate(() => {
      const img = document.querySelector('#captcha-img, #captchaImg, img[src*="captcha_gen.php"]');
      if (img && !img.complete) {
        return new Promise(resolve => { img.onload = img.onerror = resolve; });
      }
    }).catch(() => {});
    await this.page.waitForTimeout(100);

    // Trigger a controlled refresh and capture the exact SVG response from the server (with query string)
    const [response] = await Promise.all([
      this.page.waitForResponse(resp => resp.url().includes('captcha_gen.php') && resp.url().includes('?') && resp.status() === 200, { timeout: 10000 }),
      this.page.click('#btnRefreshCaptcha')
    ]);

    const svgContent = await response.text();
    const match = svgContent.match(/(\d+)\s*([\+\-])\s*(\d+)\s*=\s*\?/);
    if (!match) {
      throw new Error(`Failed to parse Math CAPTCHA from SVG: ${svgContent}`);
    }

    const num1 = parseInt(match[1], 10);
    const op = match[2];
    const num2 = parseInt(match[3], 10);
    const answer = op === '+' ? (num1 + num2) : (num1 - num2);

    await captchaInput.first().fill(answer.toString());
    return answer;
  }

  /**
   * Performs end-to-end login via the UI
   */
  async login(email, password, expectedRedirect = '/dashboard', loginUrl = 'auth/login.php') {
    await this.page.addInitScript(() => {
      const hourKey = new Date().toISOString().slice(0, 13);
      sessionStorage.setItem(`sa_backup_scheduler_tick_${hourKey}`, '1');
    });
    const isAlreadyOnLogin = this.page.url().includes('login.php') || this.page.url().endsWith('/login');
    if (!isAlreadyOnLogin) {
      await this.page.goto(loginUrl, { waitUntil: 'domcontentloaded' });
    }
    
    // Check if already logged in
    if (this.page.url().includes('dashboard') || this.page.url().includes('student_management')) {
      return true;
    }

    for (let attempt = 1; attempt <= 3; attempt++) {
      await this.page.fill('#exampleInputEmail1', email);
      await this.page.fill('#exampleInputPassword1', password);

      await this.solveMathCaptcha();

      // Submit
      await Promise.all([
        this.page.waitForNavigation({ timeout: 15000 }).catch(() => {}),
        this.page.click('#loginSubmit')
      ]);

      if (this.page.url().includes('verify_2fa.php')) {
        const secret = process.env.E2E_ADMIN_TOTP_SECRET || '';
        if (!secret) throw new Error('E2E_ADMIN_TOTP_SECRET is required for the configured two-factor test account.');
        await this.page.fill('input[name="code"]', generateTotp(secret));
        await Promise.all([
          this.page.waitForNavigation({ timeout: 15000 }),
          this.page.click('button[type="submit"]')
        ]);
      }

      // Check for error alert
      const alertDanger = this.page.locator('.alert-danger');
      if (await alertDanger.isVisible().catch(() => false)) {
        const errorText = await alertDanger.innerText();
        const isRetryableError = errorText.toLowerCase().includes('captcha')
          || errorText.toLowerCase().includes('security verification')
          || errorText.toLowerCase().includes('verification')
          || errorText.toLowerCase().includes('security token')
          || errorText.toLowerCase().includes('csrf');
        if (isRetryableError && attempt < 3) {
          await this.page.context().clearCookies();
          await this.page.goto(loginUrl, { waitUntil: 'domcontentloaded' });
          await this.page.waitForTimeout(500);
          continue;
        }
        throw new Error(`Login failed with error: ${errorText.trim()}`);
      }
      break;
    }

    // Verify authenticated landing
    await this.page.waitForLoadState('domcontentloaded');
    const finalUrl = this.page.url();
    if (/\/(?:auth\/login\.php|login|auth\/verify_2fa\.php|auth\/setup_2fa\.php)(?:\?|$)/.test(finalUrl)) {
      throw new Error(`Login did not reach an authenticated page: ${finalUrl}`);
    }
    return true;
  }

  /**
   * Performs logout
   */
  async logout() {
    // Check if logout button or link exists
    const logoutBtn = this.page.locator('a[href*="logout.php"], button[data-action="logout"]');
    if (await logoutBtn.first().isVisible().catch(() => false)) {
      await logoutBtn.first().click();
      await this.page.waitForURL(/login\.php/, { timeout: 10000 }).catch(() => {});
    } else {
      await this.page.goto('auth/logout.php', { waitUntil: 'domcontentloaded' });
    }
  }

  /**
   * Helper to verify no PHP warnings, notices, or fatal errors in the DOM
   */
  async assertNoPhpErrors() {
    const pageContent = await this.page.content();
    const phpErrors = [];

    if (/<b>Fatal error<\/b>:/i.test(pageContent)) {
      phpErrors.push('Fatal error detected');
    }
    if (/<b>Warning<\/b>:/i.test(pageContent)) {
      phpErrors.push('PHP Warning detected');
    }
    if (/<b>Notice<\/b>:/i.test(pageContent)) {
      phpErrors.push('PHP Notice detected');
    }
    if (/<b>Deprecated<\/b>:/i.test(pageContent)) {
      phpErrors.push('PHP Deprecated warning detected');
    }
    if (/Parse error:/i.test(pageContent)) {
      phpErrors.push('PHP Parse error detected');
    }

    if (phpErrors.length > 0) {
      throw new Error(`PHP runtime errors found in page HTML: ${phpErrors.join(', ')}`);
    }
  }
}

/**
 * Credentials provider reading from environment or .env.e2e
 */
function getTestCredentials() {
  return {
    admin: {
      email: process.env.E2E_ADMIN_EMAIL || '',
      password: process.env.E2E_ADMIN_PASSWORD || '',
    },
    staff: {
      email: process.env.E2E_STAFF_EMAIL || '',
      password: process.env.E2E_STAFF_PASSWORD || '',
    },
    student: {
      email: process.env.E2E_STUDENT_EMAIL || '',
      password: process.env.E2E_STUDENT_PASSWORD || '',
    },
    teacher: {
      email: process.env.E2E_TEACHER_EMAIL || '',
      password: process.env.E2E_TEACHER_PASSWORD || '',
      technologyId: process.env.E2E_TEACHER_TECHNOLOGY_ID || '',
    },
    accountant: {
      email: process.env.E2E_ACCOUNTANT_EMAIL || '',
      password: process.env.E2E_ACCOUNTANT_PASSWORD || '',
    },
    admissions: {
      email: process.env.E2E_ADMISSIONS_EMAIL || '',
      password: process.env.E2E_ADMISSIONS_PASSWORD || '',
    }
  };
}

module.exports = { AuthHelper, getTestCredentials, generateTotp };
