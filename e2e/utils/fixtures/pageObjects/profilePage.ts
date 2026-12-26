import { expect, Locator, Page } from '@playwright/test'
import { boxedStep } from '@/utils/decorators/boxedStep'

export const profilePageFixture = {
  profilePage: async (
    { page }: { page: Page },
    use: (profilePage: ProfilePage) => Promise<void>
  ) => {
    await use(new ProfilePage(page))
  },
}

export type ProfilePageFixtureType = {
  profilePage: ProfilePage
}

export class ProfilePage {
  constructor(
    private readonly _page: Page,
    private readonly _content = _page.locator('.ec-content-card__content'),
    private readonly _skeletonLoaders = _content.locator('.v-skeleton-loader')
  ) {}

  @boxedStep
  async goto() {
    await this._page.goto('/profile')
    return this.loaded()
  }

  @boxedStep
  async loaded() {
    await this._page.waitForURL('/profile')
    await expect(this._content).toBeVisible()
    await expect(this._skeletonLoaders).toHaveCount(0)
    return this
  }

  get content(): Locator {
    return this._content
  }
}
