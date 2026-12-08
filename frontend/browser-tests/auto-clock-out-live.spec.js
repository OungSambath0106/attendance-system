import { expect, test } from '@playwright/test'

const base = process.env.ATTENDANCE_LIVE_AUTO_CLOCK_URL
const fixture = process.env.ATTENDANCE_LIVE_AUTO_CLOCK_FIXTURE
  ? JSON.parse(process.env.ATTENDANCE_LIVE_AUTO_CLOCK_FIXTURE) : null

test('reviews an automatic clock-out through the live MySQL attendance app', async ({ browser }) => {
  test.skip(!base || !fixture, 'Set the live URL and an isolated MySQL fixture to run this test.')
  test.setTimeout(90_000)
  const admin = await browser.newPage({ viewport: { width: 390, height: 850 } })
  const employee = await browser.newPage()
  const login = async (page, email) => {
    await page.route('https://fonts.googleapis.com/**', route => route.abort())
    await page.goto(`${base}/login`)
    await page.getByLabel('Email').fill(email)
    await page.getByLabel('Password', { exact: true }).fill(fixture.password)
    const response = page.waitForResponse(r => r.url().endsWith('/auth/login'))
    await page.getByRole('button', { name: 'Login', exact: true }).click()
    expect((await response).status()).toBe(200)
  }

  try {
    await login(admin, fixture.admin)
    await admin.waitForURL('**/admin')
    await admin.getByRole('button', { name: /notifications/i }).click()
    const notification = admin.getByRole('button', { name: /Forgot to Clock Out/ })
    await expect(notification).toContainText('Scheduler QA Employee', { timeout: 20_000 })
    const originalDate = new Intl.DateTimeFormat('en', { dateStyle: 'long', timeZone: 'UTC' })
      .format(new Date(`${fixture.attendanceDate}T00:00:00Z`))
    await expect(notification).toContainText(originalDate)
    const opened = admin.waitForResponse(r => r.url().endsWith(`/api/v1/admin/attendances/${fixture.attendanceId}`))
    const marked = admin.waitForResponse(r => /\/notifications\/[^/]+\/read$/.test(r.url()))
    await notification.click()
    expect((await marked).ok()).toBeTruthy()
    const record = await (await opened).json()
    expect(record.data).toMatchObject({
      id: fixture.attendanceId, attendance_date: fixture.attendanceDate, clock_out_method: 'automatic',
      is_auto_clock_out: true, missing_clock_out: true, working_minutes: 480, overtime_minutes: 0,
    })
    await expect(admin).toHaveURL(new RegExp(`/admin/attendances/${fixture.attendanceId}$`))
    await expect(admin.getByRole('heading', { name: 'Scheduler QA Employee' })).toBeVisible()
    await expect(admin.getByText('Provisional Working Hours')).toBeVisible()
    for (const width of [390, 768, 1280]) {
      await admin.setViewportSize({ width, height: 850 })
      expect(await admin.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width)
    }
    const reportParams = new URLSearchParams({ start_date: fixture.attendanceDate, end_date: fixture.attendanceDate })
    const excel = await admin.request.get(`${base}/api/v1/admin/reports/export/excel?report=daily&${reportParams}`, {
      headers: { Accept: 'application/json', Referer: `${base}/admin/reports` },
    })
    expect(excel.status()).toBe(200)
    expect(excel.headers()['content-disposition']).toContain('attendance.xlsx')

    await login(employee, fixture.employee)
    await employee.waitForURL('**/employee')
    await expect(employee.getByRole('button', { name: 'Clock In', exact: true })).toBeEnabled()
    const punch = employee.waitForResponse(r => r.url().endsWith('/attendance/clock-in'))
    await employee.getByRole('button', { name: 'Clock In', exact: true }).click()
    const response = await punch
    expect(response.status()).toBe(200)
    expect((await response.json()).data.attendance_date > fixture.attendanceDate).toBeTruthy()
    await employee.goto(`${base}/employee/history`)
    await expect(employee.getByText(/You forgot to clock out/)).toBeVisible()
    const forbidden = await employee.request.get(`${base}/api/v1/admin/attendances/${fixture.attendanceId}`, {
      headers: { Accept: 'application/json', Referer: `${base}/employee/history` },
    })
    expect(forbidden.status()).toBe(403)
  } finally {
    await admin.close()
    await employee.close()
  }
})
