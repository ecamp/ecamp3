export const promiseCanary = (value) =>
  // eslint-disable-next-line promise/param-names -- canary: lint must fail if eslint-plugin-promise is removed
  new Promise((resolve, rejected) => resolve(rejected(value)))
