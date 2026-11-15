const { chromium, expect } = require(require.resolve('@playwright/test', {paths: [process.cwd() + '/../app']}))
const { spawn } = require('node:child_process')
const { setTimeout: delay } = require('node:timers/promises')

async function run() {
  const servers = []
  let browser
  try {
    for (const [client, port] of [['app', 18511], ['admin', 18512]]) {
      servers.push(spawn('./node_modules/.bin/vite', ['--host','127.0.0.1','--strictPort','--port',String(port)], {
        cwd: '../' + client, env: {...process.env, VITE_API_URL: process.env.SHOP_TEST_URL}, stdio: 'ignore'
      }))
      for (let i = 0; i < 50; i++) {
        if (await fetch('http://127.0.0.1:' + port).then(r => r.ok, () => false)) break
        await delay(200)
      }
    }
    browser = await chromium.launch({executablePath: process.env.CHROME_BIN})
    const page = await browser.newPage()
    await page.goto('http://127.0.0.1:18511/#/product/' + process.env.TEST_PRODUCT)
    await expect(page.getByRole('heading', {name: process.env.TEST_NAME})).toBeVisible()
    await page.goto('http://127.0.0.1:18512/')
    await page.getByLabel('Email address').fill(process.env.TEST_OWNER)
    await page.getByLabel('Password').fill(process.env.TEST_PASSWORD)
    await page.getByRole('button', {name:'Sign in'}).click()
    await expect(page.locator('.metrics')).toBeVisible()
    await page.getByRole('link', {name:'Orders', exact:true}).click()
    await expect(page.locator('tbody')).toContainText(process.env.TEST_ORDER)
  } finally {
    if (browser) await browser.close()
    for (const server of servers) server.kill()
  }
}
run().catch(error => {console.error(error); process.exitCode = 1})
