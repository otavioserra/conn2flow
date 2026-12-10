const { chromium } = require('@playwright/test');
const fs = require('fs');

(async () => {
  const browser = await chromium.launch({ headless: true });
  const results = [];
  try {
    for (const route of ['noticias', 'artigos', 'notas']) {
      const page = await browser.newPage();
      const errors = [];
      page.on('pageerror', error => errors.push(error.message));
      page.on('console', message => { if (message.type() === 'error') errors.push(message.text()); });
      const response = await page.goto(`https://transformamp.com/${route}/`, { waitUntil: 'networkidle' });
      const dates = await page.locator('main').evaluate(main =>
        [...main.innerText.matchAll(/(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2})H(\d{2})/gi)]
          .map(m => `${m[3]}-${m[2]}-${m[1]} ${m[4]}:${m[5]}`));
      const descending = dates.every((date, i) => i === 0 || dates[i - 1] >= date);
      const incidentDate = dates.some(date => date.startsWith('2026-12-10 08:34'));
      const result = { route, http: response.status(), dateOccurrences: dates.length,
        firstDates: [...new Set(dates)].slice(0, 5), descending, incidentDate, errors };
      results.push(result);
      if (result.http !== 200 || dates.length === 0 || !descending || incidentDate || errors.length)
        throw new Error(`Validation failed for ${route}`);
      await page.close();
    }
  } finally {
    await browser.close();
    fs.writeFileSync('memory/raw/active/req345-public-result.json', JSON.stringify(results, null, 2));
    console.log(JSON.stringify(results, null, 2));
  }
})().catch(error => { console.error(error.message); process.exitCode = 1; });
