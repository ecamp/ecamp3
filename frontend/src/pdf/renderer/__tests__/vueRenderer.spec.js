import { afterEach, beforeAll, beforeEach, expect, it, describe } from 'vitest'
import { readFileSync } from 'node:fs'
import { createPrintApi } from '@/components/print/generator/createPrintApi.js'
import fromHalJsonVuexState from './fromHalJsonVuexState.js'
import { HalcClient } from '@ecamp/halc'
import fullCampStoreContent from './fullCampStoreContent.json'
import courseActivityListStoreContent from './courseActivityListStoreContent.json'
import activityWithSingleText from './activityWithSingleText.json'
import { renderVueToPdfStructure } from '../vueRenderer.js'
import { Font } from '../reactPdfRenderer.js'
import SimpleDocument from './SimpleDocument.vue'
import CampPrint from '../../CampPrint.vue'
import { createCircularReplacer } from '@/pdf/renderer/__tests__/createCircularReplacer'
import { cloneDeep } from 'lodash-es'
import dayjs from '../../../helpers/dayjs.js'
import en from '../../../locales/en.json'
import {
  compileToFunction,
  createCoreContext,
  fallbackWithLocaleChain,
  resolveValue,
  translate,
} from '@intlify/core'

// The API client is passed to the document as prop; its internals are not part of the output.
expect.addSnapshotSerializer({
  test: (value) => value instanceof HalcClient,
  serialize: () => '[halc client]',
})

const context = createCoreContext({
  locale: 'en',
  fallbackLocale: 'en',
  messages: { en },
  messageResolver: resolveValue,
  messageCompiler: compileToFunction,
  localeFallbacker: fallbackWithLocaleChain,
})

const tcMock = (...args) => {
  return translate(context, ...args)
}

beforeAll(async () => {
  const path = '../../../assets/fonts/Inter/InterDisplay-Regular.ttf'
  const font = readFileSync(new URL(path, import.meta.url)).toString('base64')
  Font.register({ family: 'InterDisplay', src: `data:font/ttf;base64,${font}` })
  await Font.load({ fontFamily: 'InterDisplay' })
})

it('renders a simple Vue component', async () => {
  // given

  // when
  const result = renderVueToPdfStructure(SimpleDocument)

  // then
  await expect(result).toMatchFileSnapshot(
    './__snapshots__/simple_Vue_component.spec.json.snap'
  )
})

describe.each(['A3', 'A4', 'A5'])('in %p format', (pageSize) => {
  describe('rendering a full camp', () => {
    it('renders the cover page', async () => {
      // given
      const store = createPrintApi(fromHalJsonVuexState(fullCampStoreContent))

      // when
      const result = renderVueToPdfStructure(CampPrint, {
        store,
        $tc: tcMock,
        locale: 'de',
        config: {
          language: 'de',
          documentName: 'Pfila 2023.pdf',
          options: { pageNumbers: false, pageSize },
          camp: store.get('/camps/c4cca3a51342'),
          contents: [
            {
              type: 'Cover',
              options: {},
            },
          ],
        },
      })

      // then
      await expect(result).toMatchFileSnapshot(
        `./__snapshots__/cover_page_${pageSize}.spec.json.snap`
      )
    })

    describe.each(['UTC', 'Europe/Zurich', 'Pacific/Tongatapu'])(
      'in timezone %s',
      (timezone) => {
        afterEach(() => {
          dayjs.tz.setDefault()
        })
        beforeEach(() => {
          dayjs.tz.setDefault(timezone)
        })

        it('renders the picasso', async () => {
          // given
          const store = createPrintApi(fromHalJsonVuexState(fullCampStoreContent))

          // when
          const result = renderVueToPdfStructure(CampPrint, {
            store,
            $tc: tcMock,
            locale: 'de',
            config: {
              language: 'de',
              documentName: 'Pfila 2023.pdf',
              options: { pageNumbers: false, pageSize },
              camp: store.get('/camps/c4cca3a51342'),
              contents: [
                {
                  type: 'Picasso',
                  options: {
                    periods: ['/periods/16b2fcffdd8e'],
                    orientation: 'L',
                    showYSPhysicalActivityDuration: true,
                    filter: {
                      period: null,
                      responsible: [],
                      day: [],
                      progressLabel: [],
                      category: [],
                    },
                  },
                },
              ],
            },
          })

          // then
          await expect(result).toMatchFileSnapshot(
            `./__snapshots__/picasso_${pageSize}.spec.json.snap`
          )
        })
      }
    )

    it('renders the story overview', async () => {
      // given
      const store = createPrintApi(fromHalJsonVuexState(fullCampStoreContent))

      // when
      const result = renderVueToPdfStructure(CampPrint, {
        store,
        $tc: tcMock,
        locale: 'de',
        config: {
          language: 'de',
          documentName: 'Pfila 2023.pdf',
          options: { pageNumbers: false, pageSize },
          camp: store.get('/camps/c4cca3a51342'),
          contents: [
            {
              type: 'Story',
              options: {
                periods: ['/periods/16b2fcffdd8e'],
                contentType: 'Storycontext',
              },
            },
          ],
        },
      })

      // then
      await expect(result).toMatchFileSnapshot(
        `./__snapshots__/story_overview_${pageSize}.spec.json.snap`
      )
    })

    it('renders the safety considerations overview', async () => {
      // given
      const store = createPrintApi(fromHalJsonVuexState(fullCampStoreContent))

      // when
      const result = renderVueToPdfStructure(CampPrint, {
        store,
        $tc: tcMock,
        locale: 'de',
        config: {
          language: 'de',
          documentName: 'Pfila 2023.pdf',
          options: { pageNumbers: false, pageSize },
          camp: store.get('/camps/c4cca3a51342'),
          contents: [
            {
              type: 'SafetyConsiderations',
              options: {
                periods: ['/periods/16b2fcffdd8e'],
                contentType: 'SafetyConsiderations',
              },
            },
          ],
        },
      })

      // then
      await expect(result).toMatchFileSnapshot(
        `./__snapshots__/safety_considerations_${pageSize}.spec.json.snap`
      )
    })

    it('renders the program', async () => {
      // given
      const store = createPrintApi(fromHalJsonVuexState(fullCampStoreContent))

      // when
      const result = renderVueToPdfStructure(CampPrint, {
        store,
        $tc: tcMock,
        locale: 'de',
        config: {
          language: 'de',
          documentName: 'Pfila 2023.pdf',
          options: { pageNumbers: false, pageSize },
          camp: store.get('/camps/c4cca3a51342'),
          contents: [
            {
              type: 'Program',
              options: {
                periods: ['/periods/16b2fcffdd8e'],
              },
            },
          ],
        },
      })

      // then
      await expect(result).toMatchFileSnapshot(
        `./__snapshots__/program_${pageSize}.spec.json.snap`
      )
    })

    it('renders a single activity', async () => {
      // given
      const store = createPrintApi(fromHalJsonVuexState(fullCampStoreContent))

      // when
      const result = renderVueToPdfStructure(CampPrint, {
        store,
        $tc: tcMock,
        locale: 'de',
        config: {
          language: 'de',
          documentName: 'Pfila 2023.pdf',
          options: { pageNumbers: false, pageSize },
          camp: store.get('/camps/c4cca3a51342'),
          contents: [
            {
              type: 'Activity',
              options: {
                activity: '/activities/7f33c504d878',
                scheduleEntry: '/schedule_entries/4bc1873a73f2',
              },
            },
          ],
        },
      })

      // then
      await expect(result).toMatchFileSnapshot(
        `./__snapshots__/single_activity_${pageSize}.spec.json.snap`
      )
    })

    it('renders the table of contents', async () => {
      // given
      const store = createPrintApi(fromHalJsonVuexState(fullCampStoreContent))

      // when
      const result = renderVueToPdfStructure(CampPrint, {
        store,
        $tc: tcMock,
        locale: 'de',
        config: {
          language: 'de',
          documentName: 'Pfila 2023.pdf',
          options: { pageNumbers: false, pageSize },
          camp: store.get('/camps/c4cca3a51342'),
          contents: [
            {
              type: 'Toc',
              options: {},
            },
          ],
        },
      })

      // then
      await expect(result).toMatchFileSnapshot(
        `./__snapshots__/table_of_contents_${pageSize}.spec.json.snap`
      )
    })

    describe('in compact mode', () => {
      it('renders the picasso with avatars', async () => {
        // given
        const store = createPrintApi(fromHalJsonVuexState(fullCampStoreContent))

        // when
        const result = renderVueToPdfStructure(CampPrint, {
          store,
          $tc: tcMock,
          locale: 'de',
          config: {
            language: 'de',
            documentName: 'Pfila 2023.pdf',
            options: { pageNumbers: false, pageSize, compact: true },
            camp: store.get('/camps/c4cca3a51342'),
            contents: [
              {
                type: 'Picasso',
                options: {
                  periods: ['/periods/16b2fcffdd8e'],
                  orientation: 'L',
                  responsibles: 'avatars',
                  filter: {
                    period: null,
                    responsible: [],
                    day: [],
                    progressLabel: [],
                    category: [],
                  },
                },
              },
            ],
          },
        })

        // then
        await expect(result).toMatchFileSnapshot(
          `./__snapshots__/picasso_compact_${pageSize}.spec.json.snap`
        )
      })

      it('renders the program', async () => {
        // given
        const store = createPrintApi(fromHalJsonVuexState(fullCampStoreContent))

        // when
        const result = renderVueToPdfStructure(CampPrint, {
          store,
          $tc: tcMock,
          locale: 'de',
          config: {
            language: 'de',
            documentName: 'Pfila 2023.pdf',
            options: { pageNumbers: false, pageSize, compact: true },
            camp: store.get('/camps/c4cca3a51342'),
            contents: [
              {
                type: 'Program',
                options: {
                  periods: ['/periods/16b2fcffdd8e'],
                  dayOverview: true,
                },
              },
            ],
          },
        })

        // then
        await expect(result).toMatchFileSnapshot(
          `./__snapshots__/program_compact_${pageSize}.spec.json.snap`
        )
      })

      it('renders the table of contents', async () => {
        // given
        const store = createPrintApi(fromHalJsonVuexState(fullCampStoreContent))

        // when
        const result = renderVueToPdfStructure(CampPrint, {
          store,
          $tc: tcMock,
          locale: 'de',
          config: {
            language: 'de',
            documentName: 'Pfila 2023.pdf',
            options: { pageNumbers: true, pageSize, compact: true },
            camp: store.get('/camps/c4cca3a51342'),
            contents: [
              {
                type: 'Toc',
                options: {},
              },
              {
                type: 'Program',
                options: {
                  periods: ['/periods/16b2fcffdd8e'],
                  dayOverview: true,
                },
              },
            ],
          },
        })

        // then
        await expect(result).toMatchFileSnapshot(
          `./__snapshots__/table_of_contents_compact_${pageSize}.spec.json.snap`
        )
      })
    })

    describe('rendering a course activity list', () => {
      it('renders the activity list', async () => {
        // given
        const store = createPrintApi(fromHalJsonVuexState(courseActivityListStoreContent))

        // when
        const result = renderVueToPdfStructure(CampPrint, {
          store,
          $tc: tcMock,
          locale: 'de',
          config: {
            language: 'de',
            documentName: 'Basiskurs.pdf',
            options: { pageNumbers: false },
            camp: store.get('/camps/5d28f99890bc'),
            contents: [
              {
                type: 'ActivityList',
                options: {
                  periods: ['/periods/88f1f55a69d7'],
                },
              },
            ],
          },
        })

        // then
        await expect(result).toMatchFileSnapshot(
          './__snapshots__/activity_list.spec.json.snap'
        )
      })
    })
  })

  describe('renders a single activity', () => {
    const campIri = activityWithSingleText['/camps/3c79b99ab424']._meta.self
    const activityIri = activityWithSingleText['/activities/63ad6efc7613']._meta.self
    const scheduleEntryIri =
      activityWithSingleText['/schedule_entries/51c110ddd923']._meta.self

    const thisTextShouldAppear = 'this text should appear'
    it.each([
      {
        name: 'with_empty_lists',
        text: `<p>another text</p>
                 <ul>
                    <li></li>
                 </ul>
                 <ul></ul>
                 <ul/>
                 <p>${thisTextShouldAppear}</p>`,
        textExpectedInOutput: thisTextShouldAppear,
      },
    ])(`with special text %j`, async ({ name, text, textExpectedInOutput }) => {
      // given
      const storeWithSingleActivity = cloneDeep(activityWithSingleText)
      storeWithSingleActivity['/content_node/single_texts/4300e3355d22'].data.html = text

      const store = createPrintApi(fromHalJsonVuexState(storeWithSingleActivity))

      // when
      const result = renderVueToPdfStructure(CampPrint, {
        store,
        $tc: tcMock,
        locale: 'de',
        config: {
          language: 'de',
          documentName: 'Morgenturnen.pdf',
          options: { pageNumbers: false, pageSize },
          camp: store.get(campIri),
          contents: [
            {
              type: 'Activity',
              options: {
                activity: activityIri,
                scheduleEntry: scheduleEntryIri,
              },
            },
          ],
        },
      })

      // then
      await expect(result).toMatchFileSnapshot(
        `./__snapshots__/single_activity_with_special_text_${name}_${pageSize}.spec.json.snap`
      )

      expect(JSON.stringify(result, createCircularReplacer())).toMatch(
        textExpectedInOutput
      )
    })
  })
})
