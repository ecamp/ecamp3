import { expect, Page } from '@playwright/test'
import { boxedStep } from '@/utils/decorators/boxedStep'
import { ESelect } from '@/utils/fixtures/components/eSelect'

export class CampProgram {
  constructor(
    private readonly _page: Page,
    private readonly _campId: string,
    private readonly _periodDescription: string,
    private readonly _periodSwitcherButton = _page.locator('.ec-period-switcher__button'),
    private readonly _periodLink = _page
      .locator('.v-overlay--active:not(.v-dialog)')
      .getByRole('link')
      .filter({ has: _page.getByText(_periodDescription, { exact: true }) }),
    private readonly _createActivityButton = _page.locator('.fab--bottom_nav'),
    private readonly _createActivityDialog = _page.locator('.v-overlay--active.v-dialog'),
    private readonly _activityTitleInput = _createActivityDialog.getByLabel('Titel'),
    _blockCategorySelectElement = _createActivityDialog.locator(
      '[name="category"] .v-select'
    ),
    private readonly _blockCategorySelect = new ESelect(_blockCategorySelectElement),
    private readonly _createActivitySubmitButton = _createActivityDialog.getByRole(
      'button',
      {
        name: /Erstellen/i,
      }
    )
  ) {}

  @boxedStep
  async goto() {
    await this._page.goto(`/camps/${this._campId}/program`)
    await this._periodSwitcherButton.click()
    await this._periodLink.click()
    await expect(this._periodSwitcherButton).toHaveText(this._periodDescription)
    await expect(this._createActivityButton).toBeVisible()
    return this
  }

  @boxedStep
  async createActivity(title: string) {
    await this._createActivityButton.click()
    await this._activityTitleInput.fill(title)
    await expect(this._blockCategorySelect.locator).toBeVisible()
    await this._blockCategorySelect.open()
    await this._blockCategorySelect.select('Essen')
    await this._createActivitySubmitButton.click()
    await expect(this._createActivityDialog).toBeHidden()
    return this
  }
}
