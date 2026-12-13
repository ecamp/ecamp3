import { test, expect, type APIRequestContext } from '@playwright/test'
import {
  bipiUser,
  bipiUserId,
  castorUser,
  castorUserId,
  grgrCampId,
} from '@/utils/constants'
import {
  expectCacheHit,
  waitForCacheMiss,
  apiGet,
  apiPatch,
  apiPost,
  apiDelete,
  getAuthContext,
  getCacheInfo,
  purgeCache,
} from '@/utils/helpers'
import collectionResponse from '@/test-data/httpCache/user_camps_collection.json'

const collectionXKeys =
  /* camps of castorUser (for detecting camps the user joins or leaves) */
  'caeba9f7e728^camps ' +
  /* Camp GRGR nach 2027 */
  '246368fc3a1a 246368fc3a1a#campCollaborations 246368fc3a1a#periods 246368fc3a1a#materialLists ' +
  /* Camp GRGR */
  '3c79b99ab424 3c79b99ab424#campCollaborations 3c79b99ab424#periods 3c79b99ab424#materialLists ' +
  /* Camp Basiskurs Wolfsstufe 2025 */
  '5d28f99890bc 5d28f99890bc#campCollaborations 5d28f99890bc#periods 5d28f99890bc#materialLists ' +
  /* Camp Harry Potter Lager */
  '6973c230d6b1 6973c230d6b1#campCollaborations 6973c230d6b1#periods 6973c230d6b1#materialLists ' +
  /* collection URI */
  '/api/users/caeba9f7e728/camps'

async function createCamp(api: APIRequestContext): Promise<string> {
  const response = await apiPost(api, '/api/camps', {
    title: 'Cache e2e test camp',
    motto: '',
    addressName: '',
    addressStreet: '',
    addressZipcode: '',
    addressCity: '',
    periods: [{ description: 'Main', start: '2031-01-01', end: '2031-01-03' }],
  })
  expect(response.status()).toBe(201)
  return `/api/camps/${(await response.json()).id}`
}

async function getCampUris(api: APIRequestContext, uri: string): Promise<string[]> {
  const response = await apiGet(api, uri)
  expect(response.status()).toBe(200)
  const body = await response.json()
  return body._links.items.map((item: { href: string }) => item.href)
}

test.describe('cache test: /users/{userId}/camps', { tag: '@mature' }, () => {
  test.describe.configure({ mode: 'serial' })

  test.beforeEach(purgeCache)

  test('caches /users/{userId}/camps for the login of the user only', async () => {
    const uri = `/api/users/${castorUserId}/camps`

    const castorApi = await getAuthContext(castorUser)

    // first request is a cache miss
    const res1 = await apiGet(castorApi, uri)
    const headers = res1.headers()
    expect(headers['xkey']).toBe(collectionXKeys)
    expect(headers['x-cache']).toBe('MISS')
    expect(await res1.json()).toEqual(collectionResponse)

    // second request is a cache hit
    await expectCacheHit(castorApi, uri)

    // another user does not get the cached response
    const bipiApi = await getAuthContext(bipiUser)
    expect(await getCacheInfo(bipiApi, uri)).toMatchObject({
      status: 403,
      cache: 'PASS',
    })
  })

  test('invalidates /users/{userId}/camps on camp patch', async () => {
    const uri = `/api/users/${bipiUserId}/camps`
    const campUri = `/api/camps/${grgrCampId}`

    const bipiApi = await getAuthContext(bipiUser)
    const mottoBefore = (await (await apiGet(bipiApi, campUri)).json()).motto

    // warm up cache
    await apiGet(bipiApi, uri)
    await expectCacheHit(bipiApi, uri)

    try {
      // touch camp
      await apiPatch(bipiApi, campUri, { motto: 'new_motto' })

      // ensure cache was invalidated
      await waitForCacheMiss(bipiApi, uri)
      await expectCacheHit(bipiApi, uri)
    } finally {
      await apiPatch(bipiApi, campUri, { motto: mottoBefore })
    }
  })

  test('invalidates /users/{userId}/camps for new and deleted camp', async () => {
    const uri = `/api/users/${bipiUserId}/camps`

    const bipiApi = await getAuthContext(bipiUser)

    // warm up cache
    await apiGet(bipiApi, uri)
    await expectCacheHit(bipiApi, uri)

    // add new camp
    const campUri = await createCamp(bipiApi)

    try {
      // ensure cache was invalidated
      await waitForCacheMiss(bipiApi, uri)
      expect(await getCampUris(bipiApi, uri)).toContain(campUri)
    } finally {
      // delete newly created camp
      await apiDelete(bipiApi, campUri)
    }

    // ensure cache was invalidated
    await waitForCacheMiss(bipiApi, uri)
    expect(await getCampUris(bipiApi, uri)).not.toContain(campUri)
  })

  test('invalidates /users/{userId}/camps when a collaboration is established or deactivated', async () => {
    const uri = `/api/users/${castorUserId}/camps`

    const bipiApi = await getAuthContext(bipiUser)
    const castorApi = await getAuthContext(castorUser)

    const campUri = await createCamp(bipiApi)

    try {
      // invite castor
      const inviteResponse = await apiPost(bipiApi, '/api/camp_collaborations', {
        camp: campUri,
        role: 'member',
        inviteEmail: castorUser,
      })
      expect(inviteResponse.status()).toBe(201)
      const collaborationId = (await inviteResponse.json()).id

      // warm up cache
      expect(await getCampUris(castorApi, uri)).not.toContain(campUri)
      await expectCacheHit(castorApi, uri)

      // castor accepts the invitation
      const acceptResponse = await apiPatch(
        castorApi,
        `/api/personal_invitations/${collaborationId}/accept`,
        {}
      )
      expect(acceptResponse.ok()).toBe(true)

      // ensure cache was invalidated
      await waitForCacheMiss(castorApi, uri)
      expect(await getCampUris(castorApi, uri)).toContain(campUri)

      // deactivate castor
      const deactivateResponse = await apiPatch(
        bipiApi,
        `/api/camp_collaborations/${collaborationId}`,
        { status: 'inactive' }
      )
      expect(deactivateResponse.ok()).toBe(true)

      // ensure cache was invalidated
      await waitForCacheMiss(castorApi, uri)
      expect(await getCampUris(castorApi, uri)).not.toContain(campUri)
    } finally {
      await apiDelete(bipiApi, campUri)
    }
  })
})
