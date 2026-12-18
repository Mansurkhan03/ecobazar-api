const { chromium, expect } = require(require.resolve('@playwright/test', {paths: [process.cwd() + '/../app']}))
const { spawn } = require('node:child_process')
const { setTimeout: delay } = require('node:timers/promises')

async function verifyStockRetry(page) {
  const id = process.env.TEST_VARIANT
  const keys = []
  await page.route('**/admin/variants/'+id+'/adjust-stock', async route => {
    const request = route.request()
    keys.push(request.headers()['idempotency-key'])
    if (keys.length > 1) return route.continue()
    const committed = await route.fetch()
    expect(committed.status()).toBe(200)
    expect(await committed.json()).toMatchObject({stockBefore:2, stockAfter:6, stockQuantity:6})
    await route.abort('connectionreset')
  })
  await page.getByRole('link', {name:/Ombor/}).click()
  const row = page.getByRole('row').filter({hasText:'Retry '})
  await row.getByRole('button', {name:'Adjust stock'}).click()
  const dialog = page.getByRole('dialog', {name:'Adjust stock'})
  await dialog.getByLabel('Quantity change').fill('4')
  await dialog.getByLabel('Reason').selectOption('manual_restock')
  await page.getByRole('button', {name:'Apply change'}).click()
  await page.getByRole('button', {name:'Retry adjustment'}).click()
  await expect(page.getByRole('status').filter({hasText:'Current stock: 6'})).toBeVisible()
  expect(keys[0]).toBeTruthy()
  expect(keys).toEqual([keys[0], keys[0]])
  console.log('Verified live Admin retry after a committed response was dropped.')
}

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
    const site='http://127.0.0.1:18511'
    const product=site+'/product/'+process.env.TEST_PRODUCT
    const sitemap=await page.request.get(site+'/sitemap.xml')
    expect(sitemap.status()).toBe(200)
    expect(sitemap.headers()['content-type']).toContain('application/xml')
    expect(await sitemap.text()).toContain('<loc>'+product+'</loc>')
    const robots=await page.request.get(site+'/robots.txt')
    expect(await robots.text()).toContain('Sitemap: '+site+'/sitemap.xml')
    expect((await page.goto(product)).status()).toBe(200)
    expect((await page.reload()).status()).toBe(200)
    await expect(page).toHaveTitle(process.env.TEST_NAME+' — Ecobazar')
    await expect(page.locator('link[rel=canonical]')).toHaveAttribute('href',product)
    await expect(page.locator('#product-schema')).toHaveCount(1)
    await expect(page.getByRole('heading', {name: process.env.TEST_NAME})).toBeVisible()
    await page.goto('http://127.0.0.1:18512/')
    await page.getByLabel('Email address').fill(process.env.TEST_OWNER)
    await page.getByLabel('Password').fill(process.env.TEST_PASSWORD)
    await page.getByRole('button', {name:'Sign in'}).click()
    await expect(page.locator('.metrics')).toBeVisible()
    await page.getByRole('link', {name:'Orders', exact:true}).click()
    await expect(page.locator('tbody')).toContainText(process.env.TEST_ORDER)
    await page.getByRole('link',{name:/Staff/}).click()
    await expect(page.locator('tbody')).toContainText(process.env.TEST_OWNER)
    await expect(page.getByRole('checkbox',{name:'Super-admin'}).first()).toBeDisabled()
    await page.getByRole('link',{name:/Audit log/}).click()
    await page.getByLabel('Action',{exact:true}).fill('order.status_changed')
    await page.getByRole('button',{name:'Search'}).click()
    await expect(page.locator('tbody tr')).toHaveCount(3)
    await page.locator('summary').first().click()
    await expect(page.locator('pre').filter({hasText:'delivered'}).first()).toBeVisible()
    await verifyStockRetry(page)
    console.log('Verified live admin staff and audit views with the order lifecycle.')
  } finally {
    if (browser) await browser.close()
    for (const server of servers) server.kill()
  }
}
run().catch(error => {console.error(error); process.exitCode = 1})
