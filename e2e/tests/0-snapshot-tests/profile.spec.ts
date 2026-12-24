import { expect } from '@playwright/test'
import { test } from '@/utils/etest'

test('renders profile page', async ({ loginPage, profilePage }) => {
  await loginPage.open()
  await loginPage.loginToCampList()
  await profilePage.goto()

  await expect(profilePage.content).toHaveScreenshot()
})
