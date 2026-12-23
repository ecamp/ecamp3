import { expect, Page } from '@playwright/test'
import { boxedStep } from '@/utils/decorators/boxedStep'

export class DialogDeletePeriod {
  constructor(
    private readonly _page: Page,
    private readonly _deletePeriodDialogOverlay = _page.locator('.v-overlay--active'),
    private readonly _periodDescriptionPromptInput = _deletePeriodDialogOverlay.locator(
      '[name="promptText"] input'
    ),
    private readonly _deletePeriodButton = _deletePeriodDialogOverlay.getByRole(
      'button',
      {
        name: /Löschen/i,
      }
    ),
    private readonly _scheduleEntryWarning = _deletePeriodDialogOverlay.getByText(
      /Dieser Lagerabschnitt enthält aktuell .*Zeitplaneintr(ag|äge)/
    ),
    private readonly _lastPeriodWarning = _deletePeriodDialogOverlay.getByText(
      /letzte Lagerabschnitt kann nicht gelöscht werden/i
    ),
    private readonly _cancelDeletePeriodButton = _deletePeriodDialogOverlay
      .locator('.v-card-actions')
      .getByRole('button', { name: /Abbrechen/i })
  ) {}

  @boxedStep
  async loaded() {
    await expect(this._periodDescriptionPromptInput).toBeVisible()
    return this
  }

  get scheduleEntryWarning() {
    return this._scheduleEntryWarning
  }

  get deletePeriodButton() {
    return this._deletePeriodButton
  }

  get periodDescriptionPromptInput() {
    return this._periodDescriptionPromptInput
  }

  get lastPeriodWarning() {
    return this._lastPeriodWarning
  }

  @boxedStep
  async fillPrompt(description: string) {
    await this._periodDescriptionPromptInput.fill(description)
    return this
  }

  @boxedStep
  async cancelDeletePeriod() {
    await this._cancelDeletePeriodButton.click()
    return this
  }

  @boxedStep
  async confirmDeletePeriod() {
    await this._deletePeriodButton.click()
    return this
  }
}
