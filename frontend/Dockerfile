FROM node:24-bookworm-slim AS web
WORKDIR /web
COPY package*.json ./
RUN npm ci
COPY . .
RUN npm run build
FROM php:8.3.36-cli-bookworm
WORKDIR /app
COPY --from=web /web/dist ./dist
COPY router.php .
USER www-data
CMD ["php","-S","0.0.0.0:5173","router.php"]
