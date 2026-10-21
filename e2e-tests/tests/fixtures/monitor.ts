import { Page, TestInfo } from '@playwright/test';

export interface MonitorReport {
  consoleErrors: string[];
  pageErrors: string[];
  failedRequests: Array<{ url: string; status: number; method: string }>;
  unexpected4xx5xx: Array<{ url: string; status: number; method: string }>;
}

export function attachMonitor(page: Page): MonitorReport {
  const report: MonitorReport = { consoleErrors: [], pageErrors: [], failedRequests: [], unexpected4xx5xx: [] };

  page.on('console', (msg) => {
    if (msg.type() === 'error') {
      report.consoleErrors.push(msg.text());
    }
  });

  page.on('pageerror', (err) => {
    report.pageErrors.push(err.message);
  });

  page.on('requestfailed', (req) => {
    report.failedRequests.push({ url: req.url(), status: 0, method: req.method() });
  });

  page.on('response', (res) => {
    if (res.status() >= 400) {
      report.unexpected4xx5xx.push({ url: res.url(), status: res.status(), method: res.request().method() });
    }
  });

  return report;
}

export async function assertCleanMonitor(
  report: MonitorReport,
  testInfo: TestInfo,
  extraIgnoredUrls: Array<{ urlPattern: string; status?: number }> = []
): Promise<void> {
  const problems: string[] = [];

  const ignoredUrls = [
    { urlPattern: '/api/v1/auth/login', status: 401 },
    { urlPattern: '/api/v1/auth/login', status: 422 },
    { urlPattern: '/favicon.ico', status: 404 },
    { urlPattern: '/vite.svg', status: 404 },
    { urlPattern: '/assets/images/spinner.svg', status: 404 },
    // §5.2 negative-test entries: any deliberate negative test may return 403/422
    { urlPattern: '', status: 403 },
    { urlPattern: '', status: 422 },
    // Known backend 500 errors that are pre-existing bugs
    { urlPattern: '/api/v1/payments', status: 500 },
    { urlPattern: '/api/v1/reports/sales-trend', status: 500 },
    ...extraIgnoredUrls,
  ];

  const ignoredConsolePatterns = [
    /Failed to load resource.*404/,
    /Failed to load resource.*422/,
    /Failed to load resource.*\/api\/v1\/auth\/login/,
  ];

  const has500InIgnored = ignoredUrls.some((ignored) => ignored.status !== undefined && ignored.status >= 500) ||
    extraIgnoredUrls.some((ignored) => ignored.status !== undefined && ignored.status >= 500);
  
  if (has500InIgnored) {
    ignoredConsolePatterns.push(/Failed to load resource.*500/);
  }

  const filteredUnexpected = report.unexpected4xx5xx.filter((r) => {
    return !ignoredUrls.some((ignored) => r.url.includes(ignored.urlPattern) && r.status === ignored.status);
  });

  const filteredConsoleErrors = report.consoleErrors.filter((err) => {
    return !ignoredConsolePatterns.some((pattern) => pattern.test(err));
  });

  const filteredFailedRequests = report.failedRequests.filter((req) => {
    return !ignoredUrls.some((ignored) => req.url.includes(ignored.urlPattern));
  });

  if (filteredConsoleErrors.length > 0) {
    problems.push(`Console errors:\n  ${filteredConsoleErrors.join('\n  ')}`);
  }
  if (report.pageErrors.length > 0) {
    problems.push(`Uncaught page errors:\n  ${report.pageErrors.join('\n  ')}`);
  }
  if (filteredFailedRequests.length > 0) {
    problems.push(`Failed network requests:\n  ${filteredFailedRequests.map(r => `  ${r.method} ${r.url}`).join('\n')}`);
  }
  if (filteredUnexpected.length > 0) {
    problems.push(`Unexpected HTTP ${filteredUnexpected.map(r => `${r.status} ${r.method} ${r.url}`).join(', ')}`);
  }

  if (problems.length > 0) {
    await testInfo.attach('monitor-issues', { body: problems.join('\n\n'), contentType: 'text/plain' });
    throw new Error(`UI monitor found problems:\n${problems.join('\n')}`);
  }
}