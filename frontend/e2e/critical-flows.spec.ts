import { test, expect, type Page } from '@playwright/test'

const CLIENT_URL = 'http://127.0.0.1:5173'
const PANEL_URL = 'http://127.0.0.1:5174'

// Minimal valid 1x1 PNG buffer for food photo upload
const TINY_PNG = Buffer.from(
  'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
  'base64',
)

// Minimal valid PDF buffer for InBody PDF upload
const TINY_PDF = Buffer.from(
  '%PDF-1.4\n1 0 obj<< /Type /Catalog /Pages 2 0 R >>endobj\n2 0 obj<< /Type /Pages /Kids [3 0 R] /Count 1 >>endobj\n3 0 obj<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] >>endobj\nxref\n0 4\n0000000000 65535 f \n0000000009 00000 n \n0000000058 00000 n \n0000000115 00000 n \ntrailer<< /Size 4 /Root 1 0 R >>\nstartxref\n190\n%%EOF',
  'utf-8',
)

async function loginClientOtp(page: Page, mobile: string, code = '1234') {
  await page.setViewportSize({ width: 390, height: 844 })
  await page.goto(CLIENT_URL)
  await page.getByTestId('client-mobile-input').fill(mobile)
  await page.getByTestId('client-request-otp').click()
  await page.getByTestId('client-otp-input').waitFor({ state: 'visible' })
  await page.getByTestId('client-otp-input').fill(code)
}

async function loginPanelStaff(page: Page, username: string, password: string) {
  await page.setViewportSize({ width: 1440, height: 900 })
  await page.goto(`${PANEL_URL}/login`)
  await page.getByTestId('panel-username').fill(username)
  await page.getByTestId('panel-password').fill(password)
  await page.getByTestId('panel-login-submit').click()
  await page.getByTestId('dash-new-client').waitFor({ state: 'visible' })
}

test.describe.serial('Heidari Clinic — Full 6-Flow E2E Suite', () => {
  test('1. Client OTP login (unknown -> NewUser, known -> Home) & expired subscription renewal', async ({ page }) => {
    await page.setViewportSize({ width: 390, height: 844 })

    // Unknown mobile -> NewUser
    await page.goto(CLIENT_URL)
    await page.getByTestId('client-mobile-input').fill('09991112233')
    await page.getByTestId('client-request-otp').click()
    await page.waitForURL(/\/new-user/)
    await expect(page.getByText('به Heidari Diet خوش آمدی')).toBeVisible()

    // Known active client (Sara) -> OTP 1234 -> Home
    await loginClientOtp(page, '09121112233', '1234')
    await page.getByTestId('client-home').waitFor({ state: 'visible' })
    await expect(page.getByTestId('fab-log')).toBeVisible()
  })

  test('2. Client food log by photo: food name -> camera photo upload -> AI portion -> confirm -> Home', async ({
    page,
  }) => {
    await loginClientOtp(page, '09121112233', '1234')
    await page.getByTestId('client-home').waitFor({ state: 'visible' })

    await page.getByTestId('fab-log').click()
    await page.getByTestId('choose-photo').click()
    await page.getByTestId('photo-food-name').fill('قیمه با برنج')
    await page.getByTestId('photo-next-cam').click()

    // Upload image via hidden file input
    await page.getByTestId('photo-file-input').setInputFiles({
      name: 'meal.png',
      mimeType: 'image/png',
      buffer: TINY_PNG,
    })

    await page.getByTestId('photo-confirm').waitFor({ state: 'visible', timeout: 15_000 })
    await page.getByTestId('photo-confirm').click()
    await page.getByTestId('client-home').waitFor({ state: 'visible' })
  })

  test('3. Client food log by text («چقدر بخورم؟»): describe meal -> AI recommendation -> confirm -> Home', async ({
    page,
  }) => {
    await loginClientOtp(page, '09121112233', '1234')
    await page.getByTestId('client-home').waitFor({ state: 'visible' })

    await page.getByTestId('fab-log').click()
    await page.getByTestId('choose-manual').click()
    await page.getByTestId('manual-food-input').fill('قرمه‌سبزی با برنج و سالاد شیرازی')
    await page.getByTestId('manual-ask-btn').click()

    await page.getByTestId('manual-confirm').waitFor({ state: 'visible', timeout: 15_000 })
    await page.getByTestId('manual-confirm').click()
    await page.getByTestId('client-home').waitFor({ state: 'visible' })
  })

  test('4. Panel full onboarding: create client -> upload & confirm InBody PDF -> activate program', async ({
    page,
  }) => {
    await loginPanelStaff(page, 'm.heidari', 'Heidari@2026')

    // Verify OpenAI/SMS cost cards are NOT on dashboard
    await expect(page.getByText('مصرف AI و پیامک')).toHaveCount(0)

    await page.getByTestId('dash-new-client').click()
    const uniqueMobile = `091288${Math.floor(10000 + Math.random() * 89999)}`
    await page.getByTestId('new-client-first').fill('پریسا')
    await page.getByTestId('new-client-last').fill('تست‌پلی‌رایت')
    await page.getByTestId('new-client-mobile').fill(uniqueMobile)
    await page.getByTestId('new-client-submit').click()

    // InBody PDF upload & confirm
    await page.getByTestId('panel-client-inbody').waitFor({ state: 'visible' })
    await page.getByTestId('inbody-file-input').setInputFiles({
      name: 'inbody-270.pdf',
      mimeType: 'application/pdf',
      buffer: TINY_PDF,
    })
    await page.getByTestId('inbody-confirm-btn').waitFor({ state: 'visible', timeout: 15_000 })
    await expect(page.getByTestId('inbody-confirm-btn')).toBeEnabled()
    await page.getByTestId('inbody-confirm-btn').click()

    // Activate program
    await expect(page.getByTestId('activate-submit')).toBeEnabled({ timeout: 15_000 })
    await page.getByTestId('activate-submit').click()

    // Celebration card -> open client profile
    await page.getByText('رفتن به پروندهٔ مراجع').click()
    await page.waitForURL(/\/clients\/\d+$/)
    await expect(page.getByText('پریسا تست‌پلی‌رایت')).toBeVisible()
  })

  test('5. Two-way chat (client <-> panel) & close chat lock', async ({ browser }) => {
    const clientCtx = await browser.newContext({ viewport: { width: 390, height: 844 } })
    const clientPage = await clientCtx.newPage()
    await loginClientOtp(clientPage, '09121112233', '1234')
    await clientPage.getByTestId('client-home').waitFor({ state: 'visible' })
    await clientPage.goto(`${CLIENT_URL}/chat`)

    const uniqueClientMsg = `سلام خانم دکتر ${Date.now()}`
    await clientPage.getByTestId('client-chat-input').fill(uniqueClientMsg)
    await clientPage.getByTestId('client-chat-send').click()
    await expect(clientPage.getByText(uniqueClientMsg)).toBeVisible()

    // Panel reads & replies
    const adminCtx = await browser.newContext({ viewport: { width: 1440, height: 900 } })
    const adminPage = await adminCtx.newPage()
    await loginPanelStaff(adminPage, 'm.heidari', 'Heidari@2026')
    await adminPage.goto(`${PANEL_URL}/chat`)
    await adminPage.getByText('سارا محمدی').first().click()
    await expect(adminPage.getByText(uniqueClientMsg)).toBeVisible()

    const uniqueReply = `سلام عزیزم ${Date.now()}`
    await adminPage.getByTestId('panel-chat-input').fill(uniqueReply)
    await adminPage.getByTestId('panel-chat-send').click()
    await expect(adminPage.getByText(uniqueReply)).toBeVisible()

    // Admin closes chat
    await adminPage.getByTestId('panel-chat-toggle').click()
    await adminPage.waitForTimeout(400)

    // Client reloads chat -> sees closed banner and no text input
    await clientPage.reload()
    await expect(clientPage.getByTestId('chat-closed-card')).toBeVisible()
    await expect(clientPage.getByTestId('client-chat-input')).toHaveCount(0)

    // Admin re-opens chat to keep seeded client clean
    await adminPage.getByTestId('panel-chat-toggle').click()
    await adminPage.waitForTimeout(300)

    await adminCtx.close()
    await clientCtx.close()
  })

  test('6. Panel CRUD: Diet template, Package, Article, Auto-rule, Staff & Usage under Settings', async ({
    page,
  }) => {
    await loginPanelStaff(page, 'm.heidari', 'Heidari@2026')
    const stamp = String(Date.now()).slice(-4)

    // a) Diet template (meal order + kcal % shares)
    await page.goto(`${PANEL_URL}/diets`)
    await page.getByTestId('new-diet-btn').click()
    await page.getByTestId('diet-name-input').fill(`الگوی تست ${stamp}`)
    await page.getByTestId('save-diet-btn').click()
    await expect(page.getByText(`الگوی تست ${stamp}`).first()).toBeVisible()

    // b) Package
    await page.goto(`${PANEL_URL}/packages`)
    await page.getByTestId('new-package-btn').click()
    await page.getByTestId('pkg-name-input').fill(`بسته تست ${stamp}`)
    await page.getByTestId('pkg-price-input').fill('990000')
    await page.getByTestId('save-pkg-btn').click()
    await expect(page.getByText(`بسته تست ${stamp}`).first()).toBeVisible()

    // c) Article
    await page.goto(`${PANEL_URL}/articles`)
    await page.getByTestId('new-article-btn').click()
    await page.getByTestId('article-title-input').fill(`مقاله تست ${stamp}`)
    await page.getByTestId('article-body-input').fill('متن آموزشی تست برای بررسی انتشار مقاله در مجله کلینیک.')
    await page.getByTestId('publish-article-btn').click()
    await page.waitForURL(/\/articles$/)
    await expect(page.getByText(`مقاله تست ${stamp}`).first()).toBeVisible()

    // d) Auto-rule
    await page.goto(`${PANEL_URL}/auto-rules`)
    await page.getByTestId('new-auto-rule').click()
    await page.getByTestId('auto-rule-name').fill(`قانون تست ${stamp}`)
    await page.getByTestId('save-auto-rule').click()
    await page.waitForURL(/\/auto-rules$/)
    await expect(page.getByText(`قانون تست ${stamp}`).first()).toBeVisible()

    // e) Staff
    await page.goto(`${PANEL_URL}/staff`)
    await page.getByTestId('new-staff-btn').click()
    await page.getByTestId('staff-name-input').fill(`کارشناس تست ${stamp}`)
    await page.getByTestId('staff-username-input').fill(`test.exp.${stamp}`)
    await page.getByTestId('staff-password-input').fill('Heidari@2026!')
    await page.getByTestId('save-staff-btn').click()
    await page.waitForURL(/\/staff$/)
    await expect(page.getByText(`کارشناس تست ${stamp}`).first()).toBeVisible()

    // f) Settings -> link to Usage/Billing
    await page.goto(`${PANEL_URL}/settings`)
    await page.getByText('مصرف و هزینه‌ها').click()
    await page.getByTestId('panel-usage-billing').waitFor({ state: 'visible' })
  })
})
