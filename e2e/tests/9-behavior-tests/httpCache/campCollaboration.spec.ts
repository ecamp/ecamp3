import { test, expect } from '@playwright/test'
import { bipiUser, bruceWayneUser, castorUser } from '@/utils/constants'
import {
  getAuthContext,
  expectCacheHit,
  waitForCacheMiss,
  apiGet,
  purgeCache,
  apiPatch,
  getCacheInfo,
} from '@/utils/helpers'
import entityResponse from '@/test-data/httpCache/camp_collaborations_entity.json'

const bipiCollaborationId = '146c0608237f'
const bipiProfileId = '5e387cad273d'

const entityXKeys =
  /* camp collaboration, its user and the user's profile */
  '146c0608237f 9145944210a7 5e387cad273d'

test.describe('cache test: /camp_collaborations/{id}', { tag: '@mature' }, () => {
  test.describe.configure({ mode: 'serial' })

  test.beforeEach(purgeCache)

  const uri = `/api/camp_collaborations/${bipiCollaborationId}`

  test('shares cache for /camp_collaborations/{id} between users with camp access', async () => {
    const bipiApi = await getAuthContext(bipiUser)

    // first request is a cache miss
    const res1 = await apiGet(bipiApi, uri)
    const headers = res1.headers()
    expect(headers['xkey']).toBe(entityXKeys)
    expect(headers['x-cache']).toBe('MISS')
    expect(await res1.json()).toEqual(entityResponse)

    // second request is a cache hit
    await expectCacheHit(bipiApi, uri)

    // request with another user with access is a cache hit
    const castorApi = await getAuthContext(castorUser)
    await expectCacheHit(castorApi, uri)

    // a user without access to the camp does not get the shared response
    const outsiderApi = await getAuthContext(bruceWayneUser)
    expect(await getCacheInfo(outsiderApi, uri)).toMatchObject({
      status: 404,
      cache: 'PASS',
    })
  })

  test('invalidates /camp_collaborations/{id} on camp collaboration patch', async () => {
    // bring data into defined state
    const bipiApi = await getAuthContext(bipiUser)
    await apiPatch(bipiApi, uri, { abbreviation: 'BP' })

    // warm up cache
    await apiGet(bipiApi, uri)
    await expectCacheHit(bipiApi, uri)

    // touch camp collaboration
    await apiPatch(bipiApi, uri, { abbreviation: null })

    // ensure cache was invalidated
    await waitForCacheMiss(bipiApi, uri)
    await expectCacheHit(bipiApi, uri)
  })

  test('invalidates /camp_collaborations/{id} on profile patch of its user', async () => {
    // bring data into defined state
    const bipiApi = await getAuthContext(bipiUser)
    await apiPatch(bipiApi, `/api/profiles/${bipiProfileId}`, {
      nickname: 'Baden-Powell',
    })

    // warm up cache
    await apiGet(bipiApi, uri)
    await expectCacheHit(bipiApi, uri)

    // touch profile
    await apiPatch(bipiApi, `/api/profiles/${bipiProfileId}`, {
      nickname: 'Bi-Pi',
    })

    // ensure cache was invalidated
    await waitForCacheMiss(bipiApi, uri)
    await expectCacheHit(bipiApi, uri)
  })
})
