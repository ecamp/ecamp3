import { expect, Locator, Page } from '@playwright/test'
import { boxedStep } from '@/utils/decorators/boxedStep'
import { DialogDeletePeriod } from '@/utils/fixtures/pageObjects/camp/admin/dialogDeletePeriod'

const pad2 = (value: number) => String(value).padStart(2, '0')

const unpaddedDate = (date: Date) =>
  `${date.getDate()}.${date.getMonth() + 1}.${date.getFullYear()}`

const paddedDate = (date: Date) =>
  `${pad2(date.getDate())}.${pad2(date.getMonth() + 1)}.${date.getFullYear()}`

class PeriodListItem {
  constructor(
    private readonly _actionsMenuButton: Locator,
    private readonly _deleteMenuItem: Locator
  ) {}

  @boxedStep
  async openActionsMenu() {
    await this._actionsMenuButton.click()
    return this
  }

  @boxedStep
  async chooseDelete() {
    await this._deleteMenuItem.click()
    return this
  }
}

export class PeriodList {
  constructor(
    private readonly _page: Page,
    private readonly _campId: string,
    private readonly _createPeriodButton = _page.getByRole('button', {
      name: /Lagerabschnitt erstellen/i,
    }),
    private readonly _periodListContentGroup = _page
      .locator('.ec-content-group')
      .filter({ has: _createPeriodButton }),
    private readonly _deleteMenuItem = _page
      .locator('.v-overlay--active')
      .getByText('Löschen', { exact: true }),
    private readonly _createPeriodDialog = _page.locator('.v-overlay--active'),
    private readonly _periodDescriptionInput = _createPeriodDialog.getByLabel(
      'Beschreibung'
    ),
    private readonly _startDateInput = _createPeriodDialog.getByLabel('Von'),
    private readonly _endDateInput = _createPeriodDialog.getByLabel('Bis'),
    private readonly _createPeriodSubmitButton = _createPeriodDialog.getByRole('button', {
      name: /Erstellen/i,
    })
  ) {}

  @boxedStep
  async goto() {
    await this._page.goto(`/camps/${this._campId}/admin/info`)
    await expect(this._createPeriodButton).toBeVisible()
    return this
  }

  private periodRowLocator(description: string) {
    return this._periodListContentGroup
      .getByRole('listitem')
      .filter({ hasText: description })
  }

  private periodTitleLocator(row: Locator) {
    return row.locator('.v-list-item-title')
  }

  private actionsMenuButtonLocator(row: Locator) {
    return row
      .getByRole('button')
      .filter({ has: this._page.locator('.mdi-dots-vertical') })
  }

  private periodListItem(description: string) {
    return new PeriodListItem(
      this.actionsMenuButtonLocator(this.periodRowLocator(description)),
      this._deleteMenuItem
    )
  }

  @boxedStep
  async onlyPeriodDescription() {
    const periods = this._periodListContentGroup.getByRole('listitem')
    await expect(periods).toHaveCount(1)
    return this.periodTitleLocator(periods).innerText()
  }

  @boxedStep
  async createPeriod(description: string, start: Date, end: Date) {
    await this._createPeriodButton.click()
    await this._periodDescriptionInput.fill(description)
    await this._startDateInput.fill(unpaddedDate(start))
    await this._endDateInput.fill(unpaddedDate(end))
    // Typing unpadded makes the debounced parse reformat the field to DD.MM.YYYY.
    await expect(this._startDateInput).toHaveValue(paddedDate(start))
    await expect(this._endDateInput).toHaveValue(paddedDate(end))
    await this._createPeriodSubmitButton.click()
    await expect(this.periodRowLocator(description)).toBeVisible()
    return this
  }

  @boxedStep
  async openDeletePeriodDialog(description: string) {
    const dialog = await this.openDeleteDialog(description)
    await dialog.loaded()
    return dialog
  }

  @boxedStep
  async openLastPeriodDeleteDialog(description: string) {
    const dialog = await this.openDeleteDialog(description)
    await expect(dialog.deletePeriodButton).toBeVisible()
    return dialog
  }

  private async openDeleteDialog(description: string) {
    const periodListItemForDescription = this.periodListItem(description)
    await periodListItemForDescription.openActionsMenu()
    await periodListItemForDescription.chooseDelete()
    return new DialogDeletePeriod(this._page)
  }

  async expectPeriodNotToExist(description: string) {
    await expect(this.periodRowLocator(description)).toHaveCount(0)
    return this
  }
}
