# Notification Service

Микросервис массовых SMS/Email-уведомлений на Laravel с PostgreSQL, RabbitMQ и Redis.

## Что реализовано

- `POST /api/v1/notifications/bulk` создает кампанию и ставит уведомления в персистентную RabbitMQ-очередь.
- Приоритеты `TRANSACTIONAL` и `MARKETING` мапятся в priority queue RabbitMQ, транзакционные сообщения получают приоритет `10`.
- Worker обрабатывает сообщения с семантикой at-least-once, блокировкой строки в БД и бизнес-идемпотентностью по статусу.
- Retry для временных ошибок провайдера выполняется через RabbitMQ retry queue с TTL и dead-letter возвратом в основную очередь.
- Hard failure от провайдера сразу переводит уведомление в `dropped`.
- `X-Idempotency-Key` защищает bulk-запрос от повторного создания кампании и уведомлений.
- `GET /api/v1/subscribers/{subscriberId}/notifications` возвращает историю и текущие статусы подписчика.
- Внешние SMS/Email шлюзы заменены mock-провайдерами.

## Запуск

```bash
docker compose up --build
```

После старта:

- API: `http://localhost:8000/api`
- RabbitMQ Management UI: `http://localhost:15673` (`app` / `secret`)

## Пример запроса

```bash
curl -i -X POST http://localhost:8000/api/v1/notifications/bulk \
  -H 'Content-Type: application/json' \
  -H 'X-Idempotency-Key: route-change-001' \
  -d '{
    "channel": "SMS",
    "priority": "TRANSACTIONAL",
    "message": "Route changed, check the app.",
    "recipient_ids": ["user-1", "user-2"]
  }'
```

История подписчика:

```bash
curl http://localhost:8000/api/v1/subscribers/user-1/notifications
```

Статус конкретного уведомления:

```bash
curl http://localhost:8000/api/v1/notifications/{notification_id}
```

## Тесты

```bash
docker compose run --rm api test
```

Integration-тесты проверяют создание bulk-кампании, дедубликацию по idempotency key, публикацию в очередь, обработку worker-ом и изменение статуса в БД.

## API

OpenAPI-описание находится в [openapi.yaml](openapi.yaml).
