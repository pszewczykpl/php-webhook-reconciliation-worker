FROM php:8.1-cli-alpine

RUN apk add --no-cache sqlite-dev curl-dev \
    && docker-php-ext-install pdo_sqlite curl

WORKDIR /app
COPY composer.json ./
COPY src ./src
COPY bin ./bin
COPY tests ./tests

CMD ["php", "bin/reconcile-worker"]
