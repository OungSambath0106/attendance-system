import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { expect, test } from '@playwright/test'

const fixturePath = process.env.ATTENDANCE_V2_QA_FIXTURE
const screenshotDirectory = process.env.ATTENDANCE_V2_QA_SCREENSHOTS || '../docs/versions/screenshots'
test.use({ screenshot: 'off', trace: 'off', video: 'off' })
test.describe.configure({ timeout: 180_000 })

test('renders employee V2 and checks attendance against isolated Laravel', async ({ browser, baseURL }) => {
  test.skip(!fixturePath, 'Requires a fresh isolated Laravel QA fixture.')
  const fixture = JSON.parse(readFileSync(fixturePath, 'utf8'))
  const mobile = { width: 390, height: 844 }
  const office = await browser.newPage({ viewport: mobile })
  const outside = await browser.newPage({ viewport: mobile, geolocation: { latitude: 11.5564, longitude: 104.9282, accuracy: 16 }, permissions: ['geolocation'] })
  const admin = await browser.newPage({ viewport: { width: 1440, height: 900 } })
  const errors = []
  for (const page of [office, outside, admin]) {
    page.on('pageerror', error => errors.push(error.message))
  }
  const screen = async (page, name) => {
    const path = new URL(page.url()).pathname
    if (path === '/employee') await expect(page.locator('.emp-stat-grid')).toBeVisible({ timeout: 15_000 })
    if (path === '/employee/profile') await expect(page.locator('.profile-identity')).toBeVisible({ timeout: 15_000 })
    if (name === 'leave-management') await expect(page.locator('.emp-stat-grid strong').first()).toHaveText('1')
    await page.screenshot({ path: resolve(screenshotDirectory, `${name}.png`), animations: 'disabled', fullPage: !(await page.locator('dialog[open]').count()) })
  }
  const heading = page => page.locator('main h1')
  async function login(page, email, home) {
    await page.goto(`${baseURL}/login`)
    await page.getByLabel('Email').fill(email)
    await page.getByLabel('Password', { exact: true }).fill(fixture.password)
    await page.getByRole('button', { name: 'Sign in' }).click()
    await expect(page).toHaveURL(`${baseURL}${home}`, { timeout: 25_000 })
    await expect(heading(page)).toBeVisible()
  }
  async function open(page, path, ready) {
    await page.goto(`${baseURL}${path}`)
    await expect(heading(page)).toBeVisible()
    await expect(ready(page)).toBeVisible()
  }
  async function patch(page, path, data) {
    const token = (await page.context().cookies()).find(cookie => cookie.name === 'XSRF-TOKEN')
    return page.request.patch(`${baseURL}/api/v1/${path}`, {
      data, headers: { Origin: baseURL, Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token.value) },
    })
  }
  try {
    await login(admin, fixture.admin, '/admin')
    await expect(admin.locator('.portal.admin .sidebar')).toBeVisible()
    await admin.getByRole('button', { name: /notifications/i }).click()
    await admin.getByRole('button', { name: /Forgot to Clock Out/ }).click()
    await expect(admin).toHaveURL(new RegExp(`/admin/attendances/${fixture.attendanceId}$`))
    await expect(admin.getByText('Missing clock-out', { exact: true }).first()).toBeVisible()
    await open(admin, '/admin', p => p.locator('.stats-grid .stat').first())
    await screen(admin, 'admin-regression')
    const baseline = process.env.ATTENDANCE_V1_QA_URL
    if (baseline === 'http://127.0.0.1:5176') {
      const v1 = await browser.newPage({ viewport: { width: 1440, height: 900 }, storageState: await admin.context().storageState() })
      try {
        await v1.route('**/api/v1/**', async route => {
          const url = new URL(route.request().url())
          const response = await admin.request.get(`${baseURL}${url.pathname}${url.search}`, { headers: { Origin: baseURL } })
          await route.fulfill({ response })
        })
        await v1.goto(`${baseline}/admin`)
        await expect(v1.locator('.stats-grid .stat').first()).toBeVisible()
        expect(await v1.locator('.sidebar nav a').allTextContents()).toEqual(await admin.locator('.sidebar nav a').allTextContents())
        await screen(v1, 'admin-v1-baseline')
      } finally { await v1.close() }
    }

    await login(office, fixture.office, '/employee')
    const clockIn = office.getByRole('button', { name: 'Clock In', exact: true })
    const clockOut = office.getByRole('button', { name: 'Clock Out', exact: true })
    await expect(clockIn).toBeEnabled()
    await screen(office, 'mobile-home-before-clock-in')
    for (const width of [320, 360, 375, 390, 430, 768, 1024, 1280, 1440, 1920]) {
      await office.setViewportSize({ width, height: 900 })
      await expect.poll(() => office.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width)
      await expect(office.locator(width < 1024 ? '.emp-dock' : '.emp-sidebar')).toBeVisible()
    }
    await office.setViewportSize({ width: 1440, height: 900 })
    await screen(office, 'desktop-home')
    await office.setViewportSize(mobile)
    await clockIn.click()
    await expect(clockOut).toBeEnabled()
    await screen(office, 'mobile-home-after-clock-in')
    expect((await patch(admin, `admin/allowed-networks/${fixture.networkId}/status`, { is_active: false })).ok()).toBeTruthy()
    await office.getByRole('button', { name: 'Retry Network Check' }).click()
    await expect(office.getByText('Unauthorized Network', { exact: true })).toBeVisible()
    await expect(clockOut).toBeEnabled()
    await clockOut.click()
    await expect(office.getByText('Attendance Completed', { exact: true }).first()).toBeVisible()
    await screen(office, 'mobile-home-after-clock-out')

    await login(outside, fixture.outside, '/employee')
    await expect(outside.getByText('Unauthorized Network', { exact: true })).toBeVisible()
    await expect(outside.getByRole('button', { name: 'Clock In', exact: true })).toBeDisabled()
    await screen(outside, 'unauthorized-network')
    await outside.getByRole('button', { name: 'Go Outside', exact: true }).click()
    const dialog = outside.getByRole('dialog', { name: 'Go Outside' })
    await dialog.getByLabel('Outside Work Purpose').selectOption({ label: 'Property Inspection' })
    await screen(outside, 'go-outside')
    const sample = await outside.evaluate(() => {
      const canvas = document.createElement('canvas')
      canvas.width = 2200
      canvas.height = 1650
      const context = canvas.getContext('2d')
      for (let row = 0; row < 20; row++) {
        for (let column = 0; column < 24; column++) {
          context.fillStyle = `hsl(${(row * 27 + column * 15) % 360} 55% 70%)`
          context.fillRect(column * 92, row * 83, 92, 83)
        }
      }
      return canvas.toDataURL('image/png').split(',')[1]
    })
    await dialog.getByLabel('Take Photo').setInputFiles({ name: 'synthetic-qa.png', mimeType: 'image/png', buffer: Buffer.from(sample, 'base64') })
    await expect(dialog.getByAltText('Compressed photo preview')).toBeVisible({ timeout: 15_000 })
    await expect(dialog.getByText('Location captured', { exact: true })).toBeVisible()
    const compressed = await dialog.getByAltText('Compressed photo preview').evaluate(async image => {
      await image.decode()
      return { width: image.naturalWidth, bytes: (await (await fetch(image.src)).blob()).size }
    })
    expect(compressed.width).toBeLessThanOrEqual(1600)
    expect(compressed.bytes).toBeLessThanOrEqual(500 * 1024)
    await screen(outside, 'photo-preview-compression')
    await dialog.getByText('Location captured', { exact: true }).scrollIntoViewIfNeeded()
    await screen(outside, 'gps-location-captured')
    const posted = outside.waitForResponse(response => response.url().endsWith('/api/v1/outside-attendances') && response.request().method() === 'POST')
    await dialog.getByRole('button', { name: 'Submit Outside Attendance' }).click()
    expect((await posted).status()).toBe(201)
    await expect(outside.getByText('Outside attendance submitted successfully.')).toBeVisible()
    await admin.getByRole('button', { name: /notifications/i }).click()
    await admin.getByRole('button', { name: /Go Outside.*QA Employee/ }).click()
    await expect(admin).toHaveURL(/\/admin\/outside-attendances\/\d+$/)
    await expect(admin.getByText('Property Inspection', { exact: true })).toBeVisible()

    await open(office, '/employee/history', p => p.locator('.emp-calendar'))
    await screen(office, 'attendance-history')
    await open(outside, '/employee/outside-attendances', p => p.getByText('Property Inspection', { exact: true }))
    await screen(outside, 'outside-attendance-history')
    await outside.getByRole('link', { name: 'View Details', exact: true }).click({ timeout: 10_000 })
    await expect(outside.getByText('104.9282', { exact: false }).first()).toBeVisible()
    await open(office, '/employee/leave', p => p.getByRole('button', { name: 'Request leave' }))
    await office.getByRole('button', { name: 'Request leave' }).click()
    const leaveForm = office.getByRole('dialog')
    await expect(leaveForm.getByLabel('Leave type').locator('option').nth(1)).toBeAttached()
    await leaveForm.getByLabel('Leave type').selectOption({ index: 1 })
    const leaveDate = new Date(`${fixture.attendanceDate}T00:00:00Z`)
    leaveDate.setUTCDate(leaveDate.getUTCDate() + 8)
    for (const field of ['Start date', 'End date']) await leaveForm.getByLabel(field).fill(leaveDate.toISOString().slice(0, 10))
    await leaveForm.getByLabel('Reason').fill('QA personal appointment')
    const requested = office.waitForResponse(response => response.url().endsWith('/api/v1/leave-requests') && response.request().method() === 'POST')
    await leaveForm.getByRole('button', { name: 'Submit', exact: true }).click()
    expect((await requested).status()).toBe(201)
    await expect(office.getByText('QA personal appointment', { exact: true })).toBeVisible()
    await screen(office, 'leave-management')
    await open(office, '/employee/holidays', p => p.locator('.holiday-calendar'))
    await screen(office, 'holidays')
    await open(office, '/employee/schedule', p => p.getByRole('heading', { name: 'Monday' }))
    await screen(office, 'work-schedule')
    const version = readFileSync(new URL('../../VERSION', import.meta.url), 'utf8').trim()
    await open(office, '/employee/profile', p => p.getByText(`Version ${version}`, { exact: true }))
    await screen(office, 'employee-profile')
    await open(office, '/employee/notifications', p => p.getByRole('button', { name: /Your leave was approved/ }))
    await screen(office, 'notifications')
    await office.getByRole('button', { name: /mark all/i }).click()
    await open(office, '/employee/profile', p => p.getByRole('button', { name: /theme/i }))
    await office.getByRole('button', { name: /theme/i }).click()
    await expect(office.locator('html')).toHaveClass(/dark/)
    await open(office, '/employee', p => p.locator('.emp-hero'))
    await screen(office, 'dark-mode')
    await open(office, '/employee/profile', p => p.locator('summary[aria-label="Language"]'))
    await office.getByRole('button', { name: /theme/i }).click()
    await office.locator('summary[aria-label="Language"]').click()
    await office.getByRole('button', { name: 'ខ្មែរ' }).click()
    await open(office, '/employee', p => p.locator('.emp-hero'))
    await expect(office.locator('html')).toHaveAttribute('lang', 'km')
    await screen(office, 'khmer-language')
    await open(office, '/employee/profile', p => p.locator('.emp-version'))
    await office.locator('.emp-profile-menu').getByRole('button').last().click()
    await expect(office).toHaveURL(`${baseURL}/login`)
    expect(errors).toEqual([])
  } finally {
    await Promise.all([office.close(), outside.close(), admin.close()])
  }
})
