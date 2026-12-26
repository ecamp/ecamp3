import { test as base } from '@playwright/test'
import { runIdFixture, RunIdFixtureType } from '@/utils/fixtures/runId'
import {
  loginPageFixture,
  LoginPageFixtureType,
} from '@/utils/fixtures/pageObjects/loginPage'
import {
  camplistPageFixture,
  CampListPageFixtureType,
} from '@/utils/fixtures/pageObjects/campListPage'
import {
  profilePageFixture,
  ProfilePageFixtureType,
} from '@/utils/fixtures/pageObjects/profilePage'
import { campFixture, CampFixtureType } from '@/utils/fixtures/domainObjects/camp'
import {
  clipboardStubFixture,
  ClipboardStubFixtureType,
} from '@/utils/fixtures/clipboardStub'

const fixtureObject = {
  ...runIdFixture,
  ...loginPageFixture,
  ...camplistPageFixture,
  ...profilePageFixture,
  ...campFixture,
  ...clipboardStubFixture,
}

export const test = base.extend<
  LoginPageFixtureType &
    CampListPageFixtureType &
    ProfilePageFixtureType &
    RunIdFixtureType &
    CampFixtureType &
    ClipboardStubFixtureType
>(fixtureObject)
