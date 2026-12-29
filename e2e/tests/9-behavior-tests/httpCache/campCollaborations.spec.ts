import { test, expect } from '@playwright/test'
import { basiskursCampId, bipiUser, bruceWayneUser, castorUser } from '@/utils/constants'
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
import collectionResponse from '@/test-data/httpCache/camp_collaborations_collection.json'

const castorCollaborationId = 'd03003838720'
const bipiProfileId = '5e387cad273d'

const collectionXKeys =
  /* camp collaborations, each followed by its user and the user's profile */
  '146c0608237f 9145944210a7 5e387cad273d ' +
  '4b0f654bf743 130684395770 22dce794d4e2 ' +
  '83cdbbe00f85 bae69a1c9fcc f9f1a2f9af25 ' +
  'af9f868f0a48 48f00685a292 0870635edda6 ' +
  'd03003838720 caeba9f7e728 7d03c967be7e ' +
  'e64284adf2f2 bee7cf5b3871 d46337a76a2c ' +
  /* collection URI (for detecting addition of new camp collaborations) */
  '/api/camps/5d28f99890bc/camp_collaborations'

test.describe(
  'cache test: /camps/{campId}/camp_collaborations',
  { tag: '@mature' },
  () => {
    test.describe.configure({ mode: 'serial' })

    test.beforeEach(purgeCache)

    const uri = `/api/camps/${basiskursCampId}/camp_collaborations`

    test('shares cache for /camps/{campId}/camp_collaborations between users with camp access', async () => {
      const bipiApi = await getAuthContext(bipiUser)

      // first request is a cache miss
      const res1 = await apiGet(bipiApi, uri)
      const headers = res1.headers()
      expect(headers['xkey']).toBe(collectionXKeys)
      expect(headers['x-cache']).toBe('MISS')
      expect(await res1.json()).toEqual(collectionResponse)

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

    test('invalidates /camps/{campId}/camp_collaborations on camp collaboration patch', async () => {
      // bring data into defined state
      const bipiApi = await getAuthContext(bipiUser)
      await apiPatch(bipiApi, `/api/camp_collaborations/${castorCollaborationId}`, {
        abbreviation: 'CX',
      })

      // warm up cache
      await apiGet(bipiApi, uri)
      await expectCacheHit(bipiApi, uri)

      // touch camp collaboration
      await apiPatch(bipiApi, `/api/camp_collaborations/${castorCollaborationId}`, {
        abbreviation: 'Ca',
      })

      // ensure cache was invalidated
      await waitForCacheMiss(bipiApi, uri)
      await expectCacheHit(bipiApi, uri)
    })

    test('invalidates /camps/{campId}/camp_collaborations on profile patch of a collaborator', async () => {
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

    test('invalidates /camps/{campId}/camp_collaborations for new camp collaboration', async () => {
      const bipiApi = await getAuthContext(bipiUser)

      // warm up cache
      await apiGet(bipiApi, uri)
      await expectCacheHit(bipiApi, uri)

      // invite new collaborator to camp
      const postRes = await apiPost(bipiApi, '/api/camp_collaborations', {
        camp: `/api/camps/${basiskursCampId}`,
        role: 'guest',
        inviteEmail: 'camp-collaborations-cache-e2e@example.com',
      })
      expect(postRes.status()).toBe(201)
      const newCollaborationUri = (await postRes.json())._links.self.href

      // ensure cache was invalidated
      await waitForCacheMiss(bipiApi, uri)
      await expectCacheHit(bipiApi, uri)

      // deactivate newly created camp collaboration
      const patchRes = await apiPatch(bipiApi, newCollaborationUri, {
        status: 'inactive',
      })
      expect(patchRes.status()).toBe(200)

      // ensure cache was invalidated
      await waitForCacheMiss(bipiApi, uri)
      await expectCacheHit(bipiApi, uri)

      // delete newly created camp collaboration
      const deleteRes = await apiDelete(bipiApi, newCollaborationUri)
      expect(deleteRes.status()).toBe(204)

      // ensure cache was invalidated
      await waitForCacheMiss(bipiApi, uri)
      await expectCacheHit(bipiApi, uri)
    })
  }
)
