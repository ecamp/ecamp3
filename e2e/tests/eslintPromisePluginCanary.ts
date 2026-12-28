export const promiseCanary = (value: unknown): Promise<void> =>
  // eslint-disable-next-line promise/param-names -- canary: lint must fail if eslint-plugin-promise is removed
  new Promise((resolve, rejected) => resolve(rejected(value)))
