import { expect, test } from '@playwright/test'

test.beforeEach(async ({ page }) => { await page.route('https://fonts.googleapis.com/**', route => route.abort()) })

const employee = { id: 1, name: 'Test Employee', email: 'employee@example.test', roles: ['employee'], must_change_password: true, permissions: ['attendance.self', 'profile.self', 'leave.self'] }
const pageData = { data: [], current_page: 1, last_page: 1 }
const sizes = [320, 360, 375, 390, 430, 768, 1024, 1280, 1440, 1920]
const schedule = { scheduled_start_at: '2026-12-02T01:00:00Z', scheduled_end_at: '2026-12-02T10:00:00Z' }
const clocked = { clock_in_at: '2026-12-02T01:00:00Z', working_minutes: 0, late_minutes: 0, status: 'present' }

async function installApi(page, { authenticated = true, open = false, networkError = false } = {}) {
  let session = authenticated
  let attendance = open ? clocked : null
  let authorized = false
  await page.route('**/sanctum/csrf-cookie', route => route.fulfill({ status: 204 }))
  await page.route('**/api/v1/**', async route => {
    const request = route.request()
    const url = new URL(request.url()).pathname.replace('/api/v1', '')
    const ok = (data, extra = {}) => route.fulfill({ json: { success: true, data, ...extra } })
    if (url === '/branding') return ok({ company_name: 'CARE' })
    if (url === '/auth/login') {
      const login = request.postDataJSON()
      if (login.password !== 'valid-password') return route.fulfill({ status: 422, json: { message: 'Invalid email address or password.' } })
      session = true
      return ok(employee)
    }
    if (!session) return route.fulfill({ status: 401, json: { message: 'Unauthenticated' } })
    if (url === '/auth/me') return ok(employee)
    if (url === '/my-profile') return ok({ id: 1, employee_code: 'E-1', user: employee, department: { name: 'IT' }, position: { name: 'Associate' } })
    if (url === '/attendance/today') return ok({
      server_time: '2026-12-02T03:00:00Z', attendance_date: '2026-12-02', timezone: 'Asia/Phnom_Penh',
      schedule, attendance, can_clock_in: !attendance, can_clock_out: Boolean(attendance?.clock_in_at && !attendance.clock_out_at),
    })
    if (url === '/attendance/network-status') {
      if (networkError) return route.fulfill({ status: 503, json: { message: 'Network check unavailable' } })
      return ok({ network_verified: authorized, network_name: authorized ? 'Company Wi-Fi' : null })
    }
    if (url === '/attendance/summary') return ok([])
    if (url === '/attendance/history') return ok(pageData)
    if (url === '/attendance/clock-in' || url === '/attendance/clock-out') {
      expect(Object.keys(request.postDataJSON())).toEqual(['request_id'])
      expect(request.postDataJSON().request_id).toMatch(/^[a-f0-9-]{36}$/i)
      attendance = url.endsWith('clock-out') ? { ...clocked, clock_out_at: '2026-12-02T03:00:00Z' } : clocked
      return ok(attendance)
    }
    return route.fulfill({ status: 404, json: { message: 'Unavailable fixture' } })
  })
  return { authorize() { authorized = true } }
}

test('redirects a protected page and validates the login form', async ({ page }) => {
  await installApi(page, { authenticated: false })
  await page.goto('/employee')
  await expect(page).toHaveURL(/login$/)
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByLabel('Email')).toBeFocused()
  await page.getByLabel('Email').fill(employee.email)
  await page.getByLabel('Password').fill('wrong-password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page.getByRole('alert')).toContainText('Invalid email')
  await page.getByLabel('Password').fill('valid-password')
  await page.getByRole('button', { name: 'Sign in' }).click()
  await expect(page).toHaveURL(/employee$/)
  await page.getByRole('link', { name: 'Change password' }).click()
  await expect(page.getByLabel('Current password')).toBeVisible()
  await page.getByRole('link', { name: 'Cancel' }).click()
  await expect(page).toHaveURL(/employee$/)
  await expect(page.getByRole('link', { name: 'Allowed Networks' })).toHaveCount(0)
  await page.goto('/admin/allowed-networks')
  await expect(page.getByRole('heading', { name: 'Access forbidden' })).toBeVisible()
})

test('retires the attendance corrections pages in both portals', async ({ page }) => {
  await installApi(page)
  await page.goto('/employee/corrections')
  await expect(page.getByRole('link', { name: 'Attendance Corrections' })).toHaveCount(0)
  await expect(page.getByRole('heading', { name: /not found/i })).toBeVisible()
  await page.getByRole('link', { name: 'Leave', exact: true }).click()
  await expect(page).toHaveURL(/employee\/leave$/)

  await page.route('**/api/v1/auth/me', route => route.fulfill({ json: { success: true, data: {
    ...employee, roles: ['hr_admin'], permissions: ['leave.review'],
  } } }))
  await page.goto('/admin/attendance-corrections')
  await expect(page.getByRole('link', { name: 'Attendance Corrections' })).toHaveCount(0)
  await expect(page.getByRole('heading', { name: /not found/i })).toBeVisible()
  await expect(page.getByRole('link', { name: 'Leave Requests', exact: true })).toBeVisible()
})

test('opens the employee holiday calendar from mobile navigation and changes month', async ({ page }) => {
  await installApi(page)
  await page.setViewportSize({ width: 360, height: 800 })
  await page.route('**/api/v1/my-holidays/calendar?*', route => {
    const month = new URL(route.request().url()).searchParams.get('month')
    const holidays = {
      '2026-12': [{ id: 1, holiday_date: '2026-12-29', name: 'Peace Day in Cambodia', type: 'public', is_cambodia_public: true }],
      '2027-01': [{ id: 2, holiday_date: '2027-01-04', name: 'Company closure', type: 'company' }],
    }
    return route.fulfill({ json: { success: true, data: holidays[month] || [] } })
  })
  await page.goto('/employee')
  await page.getByRole('link', { name: 'Holidays', exact: true }).click()
  await expect(page).toHaveURL(/\/employee\/holidays$/)
  await page.getByLabel('Month', { exact: true }).fill('2026-12')
  await expect(page.locator('.calendar-day-holiday').filter({ has: page.locator('[title="Day off"]') })).toHaveCount(4)
  const peaceDay = page.getByRole('button', { name: 'Peace Day in Cambodia' })
  await expect(peaceDay).toHaveText('Peace Day')
  await peaceDay.click()
  const details = page.getByRole('dialog', { name: 'Peace Day in Cambodia' })
  await expect(details).toContainText('29/12/2026')
  await expect(details).toContainText('Public holiday')
  await details.getByRole('button', { name: 'Close' }).click()
  await page.getByRole('button', { name: 'Next month' }).click()
  await expect(page.getByText('Company closure')).toBeVisible()
  await page.getByRole('button', { name: 'Previous month' }).click()
  await expect(peaceDay).toBeVisible()
  for (const width of [320, 768, 1024]) {
    await page.setViewportSize({ width, height: 850 })
    expect((await page.getByLabel('Month', { exact: true }).boundingBox()).width).toBeGreaterThan(190)
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width)
  }
})

test('requires a fresh successful network check for clock-in', async ({ page }) => {
  const fixture = await installApi(page)
  await page.goto('/employee')
  await expect(page.getByText('Unauthorized Network', { exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'Clock In', exact: true })).toBeDisabled()
  fixture.authorize()
  await page.getByRole('button', { name: 'Retry Network Check' }).click()
  await expect(page.getByText('Authorized Company Network', { exact: true })).toBeVisible()
  await page.getByRole('button', { name: 'Clock In', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Clock Out', exact: true })).toBeEnabled()
})

test('clock-out remains available if network status fails', async ({ page }) => {
  await installApi(page, { open: true, networkError: true })
  await page.goto('/employee')
  await expect(page.getByText('Unable to Check Network')).toBeVisible()
  await page.getByRole('button', { name: 'Clock Out', exact: true }).click()
  await expect(page.getByRole('button', { name: 'Attendance Completed', exact: true })).toBeDisabled()
})

for (const width of sizes) {
  test(`employee portal fits ${width}px without page overflow`, async ({ page }) => {
    await installApi(page, { open: true })
    await page.setViewportSize({ width, height: 860 })
    await page.goto('/employee')
    await expect(page.getByRole('button', { name: 'Clock Out', exact: true })).toBeVisible()
    expect(await page.evaluate(() => document.documentElement.scrollWidth)).toBeLessThanOrEqual(width)
  })
}


test('loads the admin catalog component and renders a department', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 720 })
  const admin = { ...employee, roles: ['hr_admin'], permissions: ['departments.manage'] }
  await page.route('**/api/v1/**', route => {
    const path = new URL(route.request().url()).pathname
    const data = path.endsWith('/auth/me') ? admin
      : path.endsWith('/admin/departments') ? { ...pageData, data: [{ id: 1, name: 'Engineering', code: 'ENG', is_active: true }] }
      : { company_name: 'CARE' }
    return route.fulfill({ json: { success: true, data } })
  })
  await page.goto('/admin/departments')
  await expect(page.getByRole('heading', { name: 'Departments' })).toBeVisible()
  const department = page.getByRole('cell', { name: 'Engineering' })
  await expect(department).toBeVisible()
  await expect(department).toHaveCSS('white-space', 'nowrap')
  const wideTableScrolls = await page.locator('.table-scroll').evaluate(wrapper =>
    wrapper.scrollWidth > wrapper.clientWidth && document.documentElement.scrollWidth <= window.innerWidth)
  expect(wideTableScrolls).toBe(true)
  await expect(page.getByRole('button', { name: 'Create', exact: true })).toBeEnabled()
})

test('displays a half day plus the remaining late hours', async ({ page }) => {
  await installApi(page, { open: true })
  await page.route('**/api/v1/attendance/today', route => route.fulfill({
    json: { success: true, data: {
      server_time: '2026-12-02T07:00:00Z', attendance_date: '2026-12-02',
      timezone: 'Asia/Phnom_Penh', schedule, half_day_minutes: 240,
      attendance: { ...clocked, clock_in_at: '2026-12-02T07:00:00Z', late_minutes: 300 },
      can_clock_out: true,
    } },
  }))
  await page.goto('/employee')
  await expect(page.getByText('Half day + 1h', { exact: true })).toBeVisible()
})

test('opens an unread leave notification and shows the request details', async ({ page }) => {
  await installApi(page)
  const eventId = 'e516a58a-0356-4b62-8f5b-a7d0567bb836'
  let readAt = null
  await page.route(/\/api\/v1\/notifications(?:\?.*)?$/, route => route.fulfill({ json: {
    success: true, unread: readAt ? 0 : 1, data: { ...pageData, data: [{
      id: eventId, data: { event: 'leave_approved', id: 42 }, read_at: readAt, created_at: '2026-12-02T07:00:00Z',
    }] },
  } }))
  await page.route(`**/api/v1/notifications/${eventId}/read`, route => {
    expect(route.request().method()).toBe('PATCH')
    readAt = '2026-12-02T07:05:00Z'
    return route.fulfill({ json: { success: true } })
  })
  const leave = {
    id: 42, start_date: '2026-12-02', end_date: '2026-12-02', start_portion: 'full_day', end_portion: 'full_day',
    total_days: 1, status: 'approved', reason: 'Family appointment', review_note: 'Approved by HR',
    leave_type_name: 'Annual leave', employee_name: employee.name, created_at: '2026-12-02T06:00:00Z',
  }
  await page.route('**/api/v1/leave-requests?*', route => route.fulfill({ json: { success: true, data: { ...pageData, data: [leave] } } }))
  await page.route('**/api/v1/leave-requests/42', route => route.fulfill({ json: { success: true, data: leave } }))
  await page.goto('/employee')
  const bell = page.getByRole('button', { name: 'Notifications (1 unread)' })
  await bell.click()
  await expect(bell).toHaveAttribute('aria-expanded', 'true')
  await page.locator('main h1').click()
  await expect(bell).toHaveAttribute('aria-expanded', 'false')
  await bell.click()
  await page.getByRole('button', { name: /Your leave was approved/ }).click()
  await expect(page).toHaveURL(/leave\?request=42$/)
  const detail = page.getByRole('dialog', { name: 'Leave request details' })
  await expect(detail.getByText('Family appointment')).toBeVisible()
  await expect(detail.getByText('Approved by HR')).toBeVisible()
  await expect(page.locator('.notification-count')).toHaveCount(0)
  await page.keyboard.press('Escape')
  await page.getByRole('button', { name: 'Details', exact: true }).click()
  await expect(detail).toBeVisible()
})

test('clears one dropdown notification and keeps it in history', async ({ page }) => {
  await installApi(page)
  const id = 'e516a58a-0356-4b62-8f5b-a7d0567bb836'
  const items = [
    { id, data: { event: 'missed_clock_out', employee_name: 'Sam Employee', attendance_date: '2026-12-02' } },
    { id: 'other', data: { event: 'other_notification' }, created_at: '2026-12-02T07:00:00Z' },
  ]
  let cleared = false
  await page.route(/\/api\/v1\/notifications(?:\?.*)?$/, route => {
    const dropdown = new URL(route.request().url()).searchParams.has('dropdown')
    const data = dropdown && cleared ? items.slice(1) : items
    return route.fulfill({ json: { success: true, unread: data.length, data: { ...pageData, data } } })
  })
  await page.route(`**/api/v1/notifications/${id}/dismiss`, route => {
    expect(route.request().method()).toBe('PATCH')
    cleared = true
    return route.fulfill({ status: 204 })
  })
  await page.goto('/employee')
  await page.getByRole('button', { name: 'Notifications (2 unread)' }).click()
  const notice = page.getByRole('listitem').filter({ hasText: 'Sam Employee' })
  await expect(notice.getByRole('img')).toHaveCount(1)
  await expect(notice.getByRole('button').first()).toHaveAccessibleName('Clear')
  await expect(notice.getByRole('button', { name: /Forgot to Clock Out/ }).locator('svg')).toHaveCount(0)
  await notice.getByRole('button', { name: 'Clear' }).click()
  await expect(notice).toHaveCount(0)
  await expect(page.getByText('other_notification')).toBeVisible()
  await page.getByRole('link', { name: 'View all notifications' }).click()
  await expect(page.getByText('Sam Employee')).toBeVisible()
  await expect(page.getByRole('button', { name: 'Clear', exact: true })).toHaveCount(0)
})

test('selects one portion for same-day leave and two for a date range', async ({ page }) => {
  await page.setViewportSize({ width: 320, height: 720 })
  await installApi(page)
  await page.route('**/api/v1/leave-types', route => route.fulfill({ json: {
    success: true, data: [{ id: 1, name: 'Annual leave' }],
  } }))
  await page.route('**/api/v1/leave-requests**', route => {
    if (route.request().method() === 'POST') {
      const body = route.request().postData()
      expect(body).toMatch(/name="start_portion"\r\n\r\nmorning/)
      expect(body).toMatch(/name="end_portion"\r\n\r\nmorning/)
      return route.fulfill({ status: 201, json: { success: true } })
    }
    return route.fulfill({ json: { success: true, data: pageData } })
  })
  await page.goto('/employee/leave')
  await page.getByRole('button', { name: 'Create', exact: true }).click()
  const form = page.getByRole('dialog')
  const single = form.getByRole('combobox', { name: 'Day Portion', exact: true })
  const first = form.getByRole('combobox', { name: 'First day portion', exact: true })
  const last = form.getByRole('combobox', { name: 'Last day portion', exact: true })
  await expect(single).toHaveValue('full_day')
  await expect(last).toHaveCount(0)
  await form.getByLabel('Start date').fill('2026-12-03')
  await form.getByLabel('End date').fill('2026-12-03')
  const dateWidths = await form.locator('.date-control').evaluateAll(fields => fields.map(field => {
    const wrapper = field.getBoundingClientRect()
    const input = field.querySelector('input').getBoundingClientRect()
    return { left: input.left - wrapper.left, right: input.right - wrapper.right }
  }))
  expect(dateWidths).toEqual([{ left: 0, right: 0 }, { left: 0, right: 0 }])
  await single.selectOption('morning')
  await expect(first).toHaveCount(0)
  await form.getByLabel('End date').fill('2026-12-04')
  await expect(first).toHaveValue('morning')
  const controlsFit = await form.locator('form').evaluate(container => {
    const bounds = container.getBoundingClientRect()
    return [...container.querySelectorAll('input, select, textarea')].every(input => {
      const field = input.getBoundingClientRect()
      return field.left >= bounds.left && field.right <= bounds.right
    })
  })
  expect(controlsFit).toBe(true)
  await last.selectOption('afternoon')
  await form.getByLabel('End date').fill('2026-12-03')
  await expect(last).toHaveCount(0)
  await expect(single).toHaveValue('morning')
  await form.getByLabel('Leave type').selectOption('1')
  await form.getByLabel('Reason').fill('Personal appointment')
  await form.getByRole('button', { name: 'Submit' }).click()
  await expect(form).toHaveCount(0)
})

test('uploads a logo and refreshes sidebar and home screen branding', async ({ page }) => {
  await installApi(page)
  const admin = { ...employee, roles: ['super_admin'], permissions: ['settings.manage'] }
  const uploaded = '/api/v1/branding/logo/610dac9a-f81b-4d53-b401-784ac3db5c6d/192'
  let logo = null
  await page.route('**/api/v1/auth/me', route => route.fulfill({ json: { success: true, data: admin } }))
  await page.route('**/api/v1/branding', route => route.fulfill({ json: { success: true, data: { company_name: 'CARE', company_logo: logo } } }))
  await page.route('**/api/v1/admin/settings', route => route.fulfill({ json: { success: true, data: {
    company_name: 'CARE', company_logo: logo, company_timezone: 'Asia/Phnom_Penh', default_language: 'en', date_format: 'DD/MM/YYYY', time_format: '12h',
  } } }))
  await page.route('**/api/v1/admin/settings/logo', route => {
    expect(route.request().postData()).toContain('name="logo"; filename="icon-192.png"')
    logo = uploaded
    return route.fulfill({ json: { success: true, data: { company_logo: logo } } })
  })
  await page.goto('/admin/settings')
  await page.getByLabel('Upload company logo').setInputFiles('public/icon-192.png')
  await expect(page.locator('.sidebar-brand img')).toHaveAttribute('src', uploaded)
  await expect(page.locator('link[rel="icon"]')).toHaveAttribute('href', uploaded)
  await expect(page.locator('link[rel="apple-touch-icon"]')).toHaveAttribute('href', uploaded.replace('/192', '/180'))
  await expect(page.locator('link[rel="manifest"]')).toHaveAttribute('href', /branding\/manifest\?logo=/)
  const language = page.locator('.language-menu summary')
  await expect(language).toHaveText('')
  await language.click()
  await expect(page.getByRole('button', { name: 'English', exact: true })).toBeVisible()
  await expect(page.getByRole('button', { name: 'ខ្មែរ', exact: true })).toBeVisible()
  await page.locator('main h1').click()
  await expect(page.locator('.language-menu')).not.toHaveAttribute('open', '')
})

test('searches inside the reference dropdown and shows an action tooltip', async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 720 })
  await installApi(page)
  const admin = { ...employee, roles: ['super_admin'], permissions: ['positions.manage'] }
  await page.route('**/api/v1/auth/me', route => route.fulfill({ json: { success: true, data: admin } }))
  await page.route('**/api/v1/admin/positions?*', route => route.fulfill({ json: { success: true, data: {
    ...pageData, data: [{ id: 1, name: 'Engineer', department_id: 2, is_active: true }],
  } } }))
  await page.route('**/api/v1/admin/options/departments?*', route => {
    const search = new URL(route.request().url()).searchParams.get('search')
    return route.fulfill({ json: { success: true, data: search === 'engineering' ? [{ id: 2, name: 'Engineering' }] : [] } })
  })
  await page.goto('/admin/positions')
  const edit = page.getByRole('button', { name: 'Edit', exact: true })
  await edit.hover()
  await expect(edit.locator('.action-tooltip')).toBeVisible()
  await edit.click()
  const dialog = page.getByRole('dialog')
  const search = dialog.getByRole('searchbox')
  await expect(search).toHaveCount(0)
  await dialog.getByRole('button', { name: 'Department', exact: true }).click()
  await expect(search).toHaveCSS('min-height', '36px')
  expect(await search.evaluate(input => {
    const bounds = input.closest('form').getBoundingClientRect()
    const field = input.getBoundingClientRect()
    return field.left >= bounds.left && field.right <= bounds.right
  })).toBe(true)
  await search.fill('engineering')
  await dialog.getByRole('button', { name: 'Engineering', exact: true }).click()
  await expect(search).toHaveCount(0)
  await expect(dialog.getByRole('button', { name: 'Department', exact: true })).toHaveText('Engineering')
})

test('keeps the logo slot empty until uploaded branding resolves after reload', async ({ page }) => {
  await installApi(page)
  const logo = '/api/v1/branding/logo/610dac9a-f81b-4d53-b401-784ac3db5c6d/192'
  let releaseBranding
  const blocked = new Promise(resolve => { releaseBranding = resolve })
  await page.route('**/api/v1/branding', async route => {
    await blocked
    return route.fulfill({ json: { success: true, data: { company_name: 'CARE', company_logo: logo } } })
  })
  await page.goto('/employee', { waitUntil: 'domcontentloaded' })
  const sidebar = page.locator('.sidebar-brand')
  await expect(sidebar.locator('.brand-logo-placeholder')).toHaveCount(1)
  await expect(sidebar.locator('img')).toHaveCount(0)
  releaseBranding()
  await expect(sidebar.locator('img')).toHaveAttribute('src', logo)
})

test('shows the saved company logo and name while branding refreshes after reload', async ({ page }) => {
  await installApi(page)
  const logo = '/api/v1/branding/logo/610dac9a-f81b-4d53-b401-784ac3db5c6d/192'
  const nextLogo = logo.replace('610dac9a', '710dac9a')
  let refreshing = false
  let release
  const blocked = new Promise(resolve => { release = resolve })
  await page.route('**/api/v1/branding', async route => {
    if (refreshing) await blocked
    return route.fulfill({ json: { success: true, data: {
      company_name: refreshing ? 'CARE Updated' : 'CARE Company',
      company_logo: refreshing ? nextLogo : logo,
    } } })
  })
  await page.goto('/employee')
  const sidebar = page.locator('.sidebar-brand')
  await expect(sidebar).toContainText('CARE Company')
  await expect.poll(() => page.evaluate(() => JSON.parse(localStorage.getItem('attendance.branding'))?.company_logo)).toBe(logo)
  refreshing = true
  await page.reload({ waitUntil: 'domcontentloaded' })
  await expect(sidebar).toContainText('CARE Company')
  await expect(sidebar.locator('img')).toHaveAttribute('src', logo)
  release()
  await expect(sidebar).toContainText('CARE Updated')
  await expect(sidebar.locator('img')).toHaveAttribute('src', nextLogo)
})

test('clicks the centered profile photo to choose and upload a replacement', async ({ page }) => {
  await installApi(page)
  let avatar = null
  await page.route('**/api/v1/my-profile', route => route.fulfill({ json: { success: true, data: {
    id: 1, employee_code: 'E-1', user: employee, avatar,
  } } }))
  await page.route('**/api/v1/my-profile/avatar', route => {
    expect(route.request().method()).toBe('POST')
    expect(route.request().postData()).toContain('name="avatar"; filename="icon-192.png"')
    avatar = 'employee-avatars/replacement.png'
    return route.fulfill({ json: { success: true } })
  })
  await page.goto('/employee/profile')
  const identity = page.locator('.profile-identity')
  const photo = identity.getByRole('button', { name: 'Change profile photo' })
  await expect(identity).toHaveCSS('text-align', 'center')
  await expect(identity.getByRole('heading', { name: employee.name })).toBeVisible()
  await expect(identity.locator('input[type=file]')).toBeHidden()
  const chooser = page.waitForEvent('filechooser')
  await photo.click()
  await (await chooser).setFiles('public/icon-192.png')
  await expect(photo.locator('img')).toHaveAttribute('src', '/api/v1/employees/1/avatar?v=replacement.png')
})

test('HR edits the single office schedule from settings', async ({ page }) => {
  await installApi(page)
  const hr = { ...employee, roles: ['hr_admin'], permissions: ['office-schedule.manage'] }
  const days = Array.from({ length: 7 }, (_, index) => ({
    day_of_week: index + 1, is_working_day: index < 5,
    start_time: index < 5 ? '08:00' : null, end_time: index < 5 ? '17:00' : null,
    break_start: null, break_end: null, break_minutes: 0, grace_minutes: 5, early_leave_grace_minutes: 0,
  }))
  await page.route('**/api/v1/auth/me', route => route.fulfill({ json: { success: true, data: hr } }))
  await page.route('**/api/v1/admin/settings/office-schedule', route => {
    if (route.request().method() === 'PUT') {
      const payload = route.request().postDataJSON().days
      expect(payload).toHaveLength(7)
      expect(payload[0].start_time).toBe('09:00')
      return route.fulfill({ json: { success: true, data: payload } })
    }
    return route.fulfill({ json: { success: true, data: days } })
  })
  await page.goto('/admin/settings')
  await expect(page.getByRole('heading', { name: 'Standard Office Schedule' })).toBeVisible()
  await expect(page.getByLabel('Upload company logo')).toHaveCount(0)
  await page.getByRole('group', { name: 'Monday' }).getByLabel('Start time').fill('09:00')
  await page.getByRole('button', { name: 'Save', exact: true }).click()
  await expect(page.getByText('Changes saved', { exact: true })).toBeVisible()
})

test('employee schedule shows the shared office hours and days off', async ({ page }) => {
  await installApi(page)
  await page.route('**/api/v1/my-schedule', route => route.fulfill({ json: {
    success: true, data: [
      { day_of_week: 1, is_working_day: true, start_time: '09:00', end_time: '17:00', break_start: '12:00', break_end: '13:00', grace_minutes: 5 },
      { day_of_week: 7, is_working_day: false },
    ],
  } }))
  await page.goto('/employee/schedule')
  await expect(page.getByRole('heading', { name: 'Standard Office Schedule' })).toBeVisible()
  await expect(page.getByRole('row', { name: /Monday/ }).getByText('09:00')).toBeVisible()
  await expect(page.getByRole('row', { name: /Sunday/ })).toContainText('Day off')
  await expect(page.getByRole('button', { name: 'Save', exact: true })).toHaveCount(0)
})

test('prints all filtered monthly report pages with hour and minute totals', async ({ page }) => {
  await installApi(page)
  const hr = { ...employee, roles: ['hr_admin'], permissions: ['reports.view', 'reports.export'] }
  await page.route('**/api/v1/auth/me', route => route.fulfill({ json: { success: true, data: hr } }))
  await page.route('**/api/v1/admin/reports/monthly?*', route => {
    const params = new URL(route.request().url()).searchParams
    const currentPage = Number(params.get('page'))
    const row = {
      employee_id: currentPage,
      employee: { user: { name: currentPage === 1 ? 'First Employee' : 'Second Employee' } },
      late_minutes: currentPage === 1 ? 15 : 65,
      early_leave_minutes: 0,
    }
    const data = params.has('start_date') ? [row] : []
    return route.fulfill({ json: {
      success: true, data: { data, current_page: currentPage, last_page: 2 },
      period: ['2026-12-01', '2026-12-31'],
    } })
  })
  await page.addInitScript(() => {
    window.print = () => {
      const report = document.querySelector('.attendance-report-print')
      window.printedReport = { text: report.textContent, visible: getComputedStyle(report).display === 'block' }
    }
  })
  await page.goto('/admin/reports')
  await page.getByLabel('Start date').fill('2026-12-01')
  await expect(page.getByRole('cell', { name: '0h 15m', exact: true })).toBeVisible()
  await expect(page.getByRole('cell', { name: '0h 0m', exact: true })).toBeVisible()
  await page.emulateMedia({ media: 'print' })
  await page.getByRole('button', { name: 'Export PDF' }).click()
  await expect.poll(() => page.evaluate(() => window.printedReport)).toEqual({
    visible: true,
    text: expect.stringMatching(/First Employee.*0h 15m.*Second Employee.*1h 5m/),
  })
})

test('filters attendance records and reports using names in the dropdowns', async ({ page }) => {
  await installApi(page)
  const hr = { ...employee, roles: ['hr_admin'], permissions: ['attendances.view', 'reports.view'] }
  const options = {
    employees: { name: 'Sam Employee', id: 12 },
    departments: { name: 'Engineering', id: 23 },
    positions: { name: 'Engineer', id: 34 },
    branches: { name: 'Head Office', id: 45 },
  }
  await page.route('**/api/v1/auth/me', route => route.fulfill({ json: { success: true, data: hr } }))
  await page.route('**/api/v1/admin/options/**', route => {
    const url = new URL(route.request().url())
    const resource = url.pathname.split('/').pop()
    const item = options[resource]
    const search = url.searchParams.get('search')
    return route.fulfill({ json: { success: true, data: item && (!search || item.name.toLowerCase().includes(search.toLowerCase())) ? [item] : [] } })
  })
  await page.route('**/api/v1/admin/attendances?*', route => route.fulfill({ json: { success: true, data: pageData } }))
  await page.route('**/api/v1/admin/reports/**', route => route.fulfill({ json: { success: true, data: pageData } }))

  for (const [path, endpoint] of [['/admin/attendances', '/api/v1/admin/attendances'], ['/admin/reports', '/api/v1/admin/reports/monthly']]) {
    await page.goto(path)
    for (const [label, resource, filter] of [
      ['Employee', 'employees', 'employee_id'], ['Department', 'departments', 'department_id'],
      ['Position', 'positions', 'position_id'], ['Branch', 'branches', 'branch_id'],
    ]) {
      const item = options[resource]
      const dropdown = page.getByRole('button', { name: label, exact: true })
      await dropdown.click()
      await page.getByRole('searchbox').fill(item.name)
      const response = page.waitForResponse(r => {
        const url = new URL(r.url())
        return url.pathname === endpoint && url.searchParams.get(filter) === String(item.id)
      })
      await page.getByRole('button', { name: item.name, exact: true }).click()
      await response
      await expect(dropdown).toHaveText(item.name)
    }
  }
})
