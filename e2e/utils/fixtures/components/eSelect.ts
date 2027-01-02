import { expect, Locator } from '@playwright/test'
import { boxedStep } from '@/utils/decorators/boxedStep'

export class ESelect {
  constructor(
    private readonly _selectRootElement: Locator,
    private readonly _selectActivator = _selectRootElement.locator(
      'input[aria-expanded]'
    ),
    private readonly _page = _selectRootElement.page()
  ) {}

  @boxedStep
  async open() {
    await this._selectRootElement.click()
    await expect(this._selectActivator).toHaveAttribute('aria-expanded', 'true')
    return this
  }

  @boxedStep
  async select(value: string) {
    const option = this.option(value)
    await expect(option).toBeVisible()
    await option.click()
    await expect(this._selectActivator).toHaveAttribute('aria-expanded', 'false')
    return this
  }

  option(value: string): Locator {
    return this._page
      .getByRole('option')
      .filter({ has: this._page.getByText(value, { exact: true }) })
  }

  get locator(): Locator {
    return this._selectRootElement
  }
}
