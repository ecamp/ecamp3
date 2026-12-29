import { expect } from '@playwright/test'
import { test } from '@/utils/etest'

test('deleting a period require an exact description', async ({ createCamp, runId }) => {
  const camp = await createCamp('J+S Lager ab 2027')
  const periods = camp.periodList
  const secondPeriod = `Second period ${runId}`
  const thirdPeriod = `Third period ${runId}`
  const nextYear = new Date().getFullYear() + 1

  await periods.goto()
  const onlyPeriod = await periods.onlyPeriodDescription()
  const lastPeriodDialog = await periods.openLastPeriodDeleteDialog(onlyPeriod)
  await expect(lastPeriodDialog.lastPeriodWarning).toBeVisible()
  await expect(lastPeriodDialog.deletePeriodButton).toBeDisabled()
  await lastPeriodDialog.cancelDeletePeriod()

  await periods.createPeriod(
    secondPeriod,
    new Date(nextYear, 1, 1),
    new Date(nextYear, 1, 3)
  )
  const deletePeriodDialog = await periods.openDeletePeriodDialog(secondPeriod)
  await expect(deletePeriodDialog.scheduleEntryWarning).toContainText(
    'keine Zeitplaneinträge'
  )
  await expect(deletePeriodDialog.deletePeriodButton).toBeDisabled()
  await deletePeriodDialog.fillPrompt('wrong')
  await expect(deletePeriodDialog.deletePeriodButton).toBeDisabled()
  await deletePeriodDialog.cancelDeletePeriod()

  const reopenedDialog = await periods.openDeletePeriodDialog(secondPeriod)
  await expect(reopenedDialog.periodDescriptionPromptInput).toHaveValue('')
  await expect(reopenedDialog.deletePeriodButton).toBeDisabled()
  await reopenedDialog.fillPrompt(secondPeriod)
  await expect(reopenedDialog.deletePeriodButton).toBeEnabled()
  await reopenedDialog.confirmDeletePeriod()
  await periods.expectPeriodNotToExist(secondPeriod)

  await periods.createPeriod(
    thirdPeriod,
    new Date(nextYear, 2, 1),
    new Date(nextYear, 2, 3)
  )

  await camp.program(thirdPeriod).goto()

  await camp.program(thirdPeriod).createActivity(`Activity one ${runId}`)
  await camp.program(thirdPeriod).createActivity(`Activity two ${runId}`)

  await periods.goto()
  const populatedDeleteDialog = await periods.openDeletePeriodDialog(thirdPeriod)
  await expect(populatedDeleteDialog.scheduleEntryWarning).toContainText(
    '2 Zeitplaneinträge'
  )
  await expect(populatedDeleteDialog.deletePeriodButton).toBeDisabled()
  await populatedDeleteDialog.fillPrompt('wrong')
  await expect(populatedDeleteDialog.deletePeriodButton).toBeDisabled()
  await populatedDeleteDialog.fillPrompt(thirdPeriod)
  await expect(populatedDeleteDialog.deletePeriodButton).toBeEnabled()
  await populatedDeleteDialog.confirmDeletePeriod()
  await periods.expectPeriodNotToExist(thirdPeriod)
})
