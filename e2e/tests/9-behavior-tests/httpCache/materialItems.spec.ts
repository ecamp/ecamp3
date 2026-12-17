import { test, expect, type APIRequestContext } from '@playwright/test'
import { bipiUser, castorUser, basiskursCampId, bruceWayneUser } from '@/utils/constants'
import {
  getAuthContext,
  expectCacheHit,
  waitForCacheMiss,
  apiGet,
  purgeCache,
  apiPatch,
  apiPost,
  apiDelete,
  getCacheInfo,
} from '@/utils/helpers'
import materialListItemsResponse from '@/test-data/httpCache/material_list_items_collection.json'
import materialNodeItemsResponse from '@/test-data/httpCache/material_node_items_collection.json'

const materialListId = '049b1890fb94'
const materialNodeId = '0f869c953b6b'
const basiskursPeriodId = '88f1f55a69d7'
const basiskursCategoryId = '98f686a32238'
const contentTypeMaterialId = '3ef17bd1df72'
const contentTypeColumnLayoutId = 'f17470519474'

const materialListItemsUri = `/api/material_lists/${materialListId}/material_items`
const materialNodeItemsUri = `/api/content_node/material_nodes/${materialNodeId}/material_items`

const materialListItemsXKeys =
  /* material items */
  '12a721a69bc6 2ec64be0833b 7c1a3a8f939f ' +
  /* collection URI (for detecting addition of new material items) */
  materialListItemsUri

const materialNodeItemsXKeys =
  /* material item */
  'ad4a17b7a9be ' +
  /* collection URI (for detecting addition of new material items) */
  materialNodeItemsUri

async function createActivity(api: APIRequestContext) {
  const response = await apiPost(api, '/api/activities', {
    title: 'Activity with material',
    category: `/api/categories/${basiskursCategoryId}`,
    scheduleEntries: [
      {
        period: `/periods/${basiskursPeriodId}`,
        start: '2036-07-14T08:00:00+00:00',
        end: '2036-07-14T09:00:00+00:00',
      },
    ],
  })
  return (await response.json())._links
}

async function createContentNode(
  api: APIRequestContext,
  endpoint: string,
  contentTypeId: string,
  parentUri: string
) {
  const response = await apiPost(api, endpoint, {
    contentType: `/content_types/${contentTypeId}`,
    parent: parentUri,
    slot: '1',
  })
  return (await response.json())._links
}

async function createMaterialItem(api: APIRequestContext, owner: Record<string, string>) {
  const response = await apiPost(api, '/api/material_items', {
    article: 'Cascade',
    materialList: `/material_lists/${materialListId}`,
    ...owner,
  })
  return (await response.json())._links.self.href
}

async function warmUpCache(api: APIRequestContext, ...uris: string[]) {
  for (const uri of uris) {
    await apiGet(api, uri)
    await expectCacheHit(api, uri)
  }
}

test.describe('cache test: material item subresources', { tag: '@mature' }, () => {
  test.describe.configure({ mode: 'serial' })

  test.beforeEach(purgeCache)

  test('shares cache for /material_lists/{materialListId}/material_items between users with camp access', async () => {
    const bipiApi = await getAuthContext(bipiUser)

    // first request is a cache miss
    const res1 = await apiGet(bipiApi, materialListItemsUri)
    const headers = res1.headers()
    expect(headers['xkey']).toBe(materialListItemsXKeys)
    expect(headers['x-cache']).toBe('MISS')
    expect(await res1.json()).toEqual(materialListItemsResponse)

    // second request is a cache hit
    await expectCacheHit(bipiApi, materialListItemsUri)

    // request with another user with access is a cache hit
    const castorApi = await getAuthContext(castorUser)
    await expectCacheHit(castorApi, materialListItemsUri)

    // a user without access to the camp does not get the shared response
    const outsiderApi = await getAuthContext(bruceWayneUser)
    expect(await getCacheInfo(outsiderApi, materialListItemsUri)).toMatchObject({
      status: 404,
      cache: 'PASS',
    })
  })

  test('shares cache for /content_node/material_nodes/{materialNodeId}/material_items between users with camp access', async () => {
    const bipiApi = await getAuthContext(bipiUser)

    // first request is a cache miss
    const res1 = await apiGet(bipiApi, materialNodeItemsUri)
    const headers = res1.headers()
    expect(headers['xkey']).toBe(materialNodeItemsXKeys)
    expect(headers['x-cache']).toBe('MISS')
    expect(await res1.json()).toEqual(materialNodeItemsResponse)

    // second request is a cache hit
    await expectCacheHit(bipiApi, materialNodeItemsUri)

    // request with another user with access is a cache hit
    const castorApi = await getAuthContext(castorUser)
    await expectCacheHit(castorApi, materialNodeItemsUri)

    // a user without access to the camp does not get the shared response
    const outsiderApi = await getAuthContext(bruceWayneUser)
    expect(await getCacheInfo(outsiderApi, materialNodeItemsUri)).toMatchObject({
      status: 404,
      cache: 'PASS',
    })
  })

  test('invalidates /material_lists/{materialListId}/material_items on material item patch', async () => {
    const materialItemUri = '/api/material_items/12a721a69bc6'

    // bring data into defined state
    const bipiApi = await getAuthContext(bipiUser)
    await apiPatch(bipiApi, materialItemUri, { article: 'Spaten' })

    await warmUpCache(bipiApi, materialListItemsUri)

    // touch material item
    await apiPatch(bipiApi, materialItemUri, { article: 'Schaufel' })

    // ensure cache was invalidated
    await waitForCacheMiss(bipiApi, materialListItemsUri)
    await expectCacheHit(bipiApi, materialListItemsUri)

    // restore material item
    await apiPatch(bipiApi, materialItemUri, { article: 'Spaten' })
  })

  test('invalidates /content_node/material_nodes/{materialNodeId}/material_items on material item patch', async () => {
    const materialItemUri = '/api/material_items/ad4a17b7a9be'

    // bring data into defined state
    const bipiApi = await getAuthContext(bipiUser)
    await apiPatch(bipiApi, materialItemUri, { article: 'Schnur' })

    await warmUpCache(bipiApi, materialNodeItemsUri)

    // touch material item
    await apiPatch(bipiApi, materialItemUri, { article: 'Seil' })

    // ensure cache was invalidated
    await waitForCacheMiss(bipiApi, materialNodeItemsUri)
    await expectCacheHit(bipiApi, materialNodeItemsUri)

    // restore material item
    await apiPatch(bipiApi, materialItemUri, { article: 'Schnur' })
  })

  test.describe('invalidates material item subresources for new material item', () => {
    test.describe.configure({ retries: 3 })

    test('try', async () => {
      const bipiApi = await getAuthContext(bipiUser)

      await warmUpCache(bipiApi, materialListItemsUri, materialNodeItemsUri)

      // add new material item to material list and material node
      const newMaterialItemUri = await createMaterialItem(bipiApi, {
        materialNode: `/content_node/material_nodes/${materialNodeId}`,
      })

      // ensure cache was invalidated
      await waitForCacheMiss(bipiApi, materialListItemsUri)
      await waitForCacheMiss(bipiApi, materialNodeItemsUri)
      await expectCacheHit(bipiApi, materialListItemsUri)
      await expectCacheHit(bipiApi, materialNodeItemsUri)

      // delete newly created material item
      await apiDelete(bipiApi, newMaterialItemUri)

      // ensure cache was invalidated
      await waitForCacheMiss(bipiApi, materialListItemsUri)
      await waitForCacheMiss(bipiApi, materialNodeItemsUri)
      await expectCacheHit(bipiApi, materialListItemsUri)
      await expectCacheHit(bipiApi, materialNodeItemsUri)
    })
  })
})

test.describe(
  'cache test: material item subresources after database cascade deletes',
  { tag: '@mature' },
  () => {
    test.beforeEach(purgeCache)

    test('invalidates /material_lists/{materialListId}/material_items when deleting the period of a material item', async () => {
      const bipiApi = await getAuthContext(bipiUser)

      const periodRes = await apiPost(bipiApi, '/api/periods', {
        camp: `/camps/${basiskursCampId}`,
        description: 'Temporary period',
        start: '2037-07-13',
        end: '2037-07-14',
      })
      const periodUri = (await periodRes.json())._links.self.href

      try {
        await createMaterialItem(bipiApi, { period: periodUri })
        await warmUpCache(bipiApi, materialListItemsUri)

        // the database deletes the material items of the period
        await apiDelete(bipiApi, periodUri)

        // ensure cache was invalidated
        await waitForCacheMiss(bipiApi, materialListItemsUri)
        await expectCacheHit(bipiApi, materialListItemsUri)
      } finally {
        await apiDelete(bipiApi, periodUri)
      }
    })

    test('invalidates material item subresources when deleting the activity of a material item', async () => {
      const bipiApi = await getAuthContext(bipiUser)

      const activity = await createActivity(bipiApi)

      try {
        const materialNode = await createContentNode(
          bipiApi,
          '/api/content_node/material_nodes',
          contentTypeMaterialId,
          activity.rootContentNode.href
        )
        await createMaterialItem(bipiApi, { materialNode: materialNode.self.href })
        const newMaterialNodeItemsUri = materialNode.materialItems.href
        await warmUpCache(bipiApi, materialListItemsUri, newMaterialNodeItemsUri)

        // the database deletes the content nodes of the activity and their material items
        await apiDelete(bipiApi, activity.self.href)

        // ensure cache was invalidated
        await waitForCacheMiss(bipiApi, materialListItemsUri)
        await expect
          .poll(() => getCacheInfo(bipiApi, newMaterialNodeItemsUri))
          .toMatchObject({ status: 404, cache: 'PASS' })
      } finally {
        await apiDelete(bipiApi, activity.self.href)
      }
    })

    test('invalidates material item subresources when deleting a parent content node of a material item', async () => {
      const bipiApi = await getAuthContext(bipiUser)

      const activity = await createActivity(bipiApi)

      try {
        const columnLayout = await createContentNode(
          bipiApi,
          '/api/content_node/column_layouts',
          contentTypeColumnLayoutId,
          activity.rootContentNode.href
        )
        const materialNode = await createContentNode(
          bipiApi,
          '/api/content_node/material_nodes',
          contentTypeMaterialId,
          columnLayout.self.href
        )
        await createMaterialItem(bipiApi, { materialNode: materialNode.self.href })
        const newMaterialNodeItemsUri = materialNode.materialItems.href
        await warmUpCache(bipiApi, materialListItemsUri, newMaterialNodeItemsUri)

        // the database deletes the material node and its material items
        await apiDelete(bipiApi, columnLayout.self.href)

        // ensure cache was invalidated
        await waitForCacheMiss(bipiApi, materialListItemsUri)
        await expect
          .poll(() => getCacheInfo(bipiApi, newMaterialNodeItemsUri))
          .toMatchObject({ status: 404, cache: 'PASS' })
      } finally {
        await apiDelete(bipiApi, activity.self.href)
      }
    })
  }
)
