FROM rclone/rclone:1.76.0 AS rclone
FROM node:26.12.1-alpine AS test
COPY --from=rclone /usr/local/bin/rclone /usr/local/bin/rclone
WORKDIR /app
COPY package.json mirror.mjs mirror.test.mjs ./
RUN npm run lint:check && npm test

FROM node:26.12.1-alpine
COPY --from=test /usr/local/bin/rclone /usr/local/bin/rclone
WORKDIR /app
COPY --from=test /app/package.json /app/mirror.mjs ./
USER node
CMD ["npm", "start"]
