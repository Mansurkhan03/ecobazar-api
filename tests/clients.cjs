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
  await page.getByRole('link', {name:/Inventory/}).click()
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

async function verifyReturnRetry(page, site) {
  const path = '/orders/' + process.env.TEST_ORDER_ID
  await page.evaluate(token => sessionStorage.setItem('access', token), process.env.TEST_BUYER)
  await page.goto(site + path)
  const keys = []
  let original
  await page.route('**/api' + path + '/returns', async route => {
    keys.push(route.request().headers()['idempotency-key'])
    if (keys.length > 1) return route.continue()
    const committed = await route.fetch()
    expect(committed.status()).toBe(201)
    original = await committed.json()
    await route.abort('connectionreset')
  })
  await page.getByRole('button', {name:/Return request/}).click()
  await page.getByRole('checkbox', {name:/Apples/}).check()
  await page.getByLabel('Reason', {exact:true}).fill('One extra item')
  await page.getByRole('button', {name:'Submit return'}).click()
  const response = page.waitForResponse(r => r.url().endsWith(path + '/returns') && r.request().method() === 'POST')
  await page.getByRole('button', {name:'Retry return'}).click()
  const replay = await response
  expect(replay.status()).toBe(200)
  expect(await replay.json()).toEqual(original)
  expect(keys[0]).toBeTruthy()
  expect(keys).toEqual([keys[0], keys[0]])
  await expect(page.locator('.returns article')).toHaveCount(1)
  await expect(page.getByText('Return #' + original.id + ' · requested')).toBeVisible()
  await expect(page.getByRole('button', {name:/Return request/})).toHaveCount(0)
  console.log('Verified live return replay after dropping the committed response.')
}

async function verifyRefundRetry(page) {
  const path = '/admin/orders/' + process.env.TEST_ORDER_ID + '/refunds'
  const attempts = []
  let original
  await page.route('**/api' + path, async route => {
    const req = route.request()
    attempts.push({key:req.headers()['idempotency-key'], body:req.postDataJSON()})
    if (attempts.length > 1) return route.continue()
    const committed = await route.fetch()
    expect(committed.status()).toBe(201)
    original = await committed.json()
    await route.abort('connectionreset')
  })
  await page.getByRole('button', {name:'View', exact:true}).click()
  await page.getByLabel('Amount (tiyin)').fill('100')
  await page.getByLabel('Refund reason').fill('Retry check')
  page.once('dialog', dialog => dialog.accept())
  await page.getByRole('button', {name:'Record refund'}).click()
  const response = page.waitForResponse(r => r.url().endsWith(path) && r.request().method() === 'POST')
  page.once('dialog', dialog => dialog.accept())
  await page.getByRole('button', {name:'Retry refund'}).click()
  const replay = await response
  expect(replay.status()).toBe(200)
  expect(await replay.json()).toEqual(original)
  expect(attempts[0].key).toBeTruthy()
  expect(attempts).toEqual([attempts[0], attempts[0]])
  await expect(page.getByText('Refund #' + original.id + ' · pending')).toHaveCount(1)
  await expect(page.getByLabel('Amount (tiyin)')).toHaveAttribute('max','47400')
  console.log('Verified live refund retry after a committed response was dropped.')
}

async function verifyGuestCart(browser, site) {
  const context = await browser.newContext()
  const page = await context.newPage()
  const id = process.env.TEST_CART_PRODUCT
  const api = process.env.SHOP_TEST_URL
  const seed = await page.request.put(api + '/cart/items/' + id, {data:{quantity:2}})
  expect(seed.status()).toBe(200)
  const hold = Promise.withResolvers()
  await page.route('**/api/cart', async route => {
    const response = await route.fetch()
    expect((await response.json()).items[0].quantity).toBe(2)
    await hold.promise
    await route.fulfill({response})
  }, {times:1})
  await page.goto(site + '/product/' + id)
  const add = page.getByRole('button', {name:'Add to cart'})
  await add.click()
  hold.resolve()
  const preview = page.getByRole('button', {name:'Preview cart (1)'})
  const lineInDrawer = page.locator('.drawer-line')
  await preview.click()
  await expect(lineInDrawer).toContainText('3 ×')
  await page.keyboard.press('Escape')
  await expect(page.locator('.cart-drawer')).toBeHidden()
  await add.click({clickCount:3})
  await preview.click()
  await expect(lineInDrawer).toContainText('6 ×')
  await page.getByRole('link', {name:'Go to cart'}).click()
  await expect(page).toHaveURL(site + '/cart')
  await page.reload()
  await expect(page.getByRole('spinbutton', {name:'Quantity'})).toHaveValue('6')
  const saved = await page.request.get(api + '/cart')
  const line = (await saved.json()).items[0]
  expect(line.quantity).toBe(6)
  const other = await context.newPage()
  await other.goto(site + '/cart')
  const quantity = tab => tab.getByRole('spinbutton', {name:'Quantity'})
  const increment = tab => tab.getByRole('button', {name:'Increase quantity'}).click()
  await expect(quantity(other)).toHaveValue('6')
  await increment(other)
  await expect(quantity(other)).toHaveValue('7')
  await increment(page)
  await expect(quantity(page)).toHaveValue('8')
  await other.getByRole('button', {name:'Remove'}).click()
  await expect(other.getByRole('alert')).toContainText('changed elsewhere')
  await expect(quantity(other)).toHaveValue('8')
  await other.reload()
  await expect(quantity(other)).toHaveValue('8')
  await context.close()
  console.log('Verified delayed guest cart hydration, three rapid adds, cross-tab increments and stale removal protection.')
}

async function run() {
  const servers = []
  let browser
  try {
    for (const [client, port] of [['app', 18511], ['admin', 18512]]) {
      servers.push(spawn('./node_modules/.bin/vite', ['--host','127.0.0.1','--strictPort','--port',String(port)], {
        cwd: '../' + client, env: {...process.env, VITE_RELEASE:"def5678", VITE_API_URL: process.env.SHOP_TEST_URL}, stdio: 'ignore'
      }))
      for (let i = 0; i < 50; i++) {
        if (await fetch('http://127.0.0.1:' + port).then(r => r.ok, () => false)) break
        await delay(200)
      }
    }
    browser = await chromium.launch({executablePath: process.env.CHROME_BIN})
    const page = await browser.newPage()
    const site='http://127.0.0.1:18511'
    await verifyGuestCart(browser, site)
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
    await verifyReturnRetry(page, site)
    await page.goto('http://127.0.0.1:18512/')
    await page.getByLabel('Email address').fill(process.env.TEST_OWNER)
    await page.getByLabel('Password').fill(process.env.TEST_PASSWORD)
    await page.getByRole('button', {name:'Sign in'}).click()
    await expect(page.locator('.metrics')).toBeVisible()
    const telemetry=page.waitForResponse(r=>r.url().endsWith('/telemetry') && r.request().method()==='POST')
    await page.evaluate(()=>window.dispatchEvent(new ErrorEvent('error',{message:'secret-test-123'})))
    const reported=await telemetry
    expect(reported.status()).toBe(204)
    expect(reported.request().postDataJSON()).toEqual({kind:'error',client:'admin@def5678'})
    await page.getByText('System events · 15 minutes').click()
    await expect(page.locator('details')).toContainText('API abc1234 · admin@def5678')
    await expect(page.locator('details')).toContainText('server 500')
    await expect(page.locator('details')).not.toContainText('secret-test-123')
    await page.getByRole('link', {name:'Orders', exact:true}).click()
    await expect(page.locator('tbody')).toContainText(process.env.TEST_ORDER)
    await verifyRefundRetry(page)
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
    await page.goto('http://127.0.0.1:18512/#/products')
    await page.getByText('Import and export products', {exact:true}).click()
    const download = page.waitForEvent('download')
    await page.getByRole('button',{name:'Download template'}).click()
    const template = await download
    expect(template.suggestedFilename()).toBe('template.xlsx')
    await page.getByLabel('Preview import').setInputFiles({
      name:'template.xlsx', mimeType:'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
      buffer: await require('node:fs/promises').readFile(await template.path())
    })
    await expect(page.getByRole('button',{name:'Confirm import'})).toBeVisible()
    await page.goto('http://127.0.0.1:18512/#/settings')
    await page.getByText('Telegram alerts',{exact:true}).click()
    await expect(page.locator('details .topics input[value="low_stock"]')).not.toBeChecked()
    await expect(page.locator('details .topics input')).toHaveCount(7)
    console.log('Verified live XLSX template preview and Telegram settings.')
    console.log('Verified live admin staff and audit views with the order lifecycle.')
  } finally {
    if (browser) await browser.close()
    for (const server of servers) server.kill()
  }
}
run().catch(error => {console.error(error); process.exitCode = 1})
