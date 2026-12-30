# PHASE 30 — Event-Driven Integration Foundation

## Bajarilgan ishlar
1. `docs/event-envelope-v1.schema.json` — JSON Schema asosidagi v1 event envelope.
2. `scripts/validate-event.php` — tashqi kutubxonasiz event envelope validator.
3. `tests/event-fixtures.valid.json` va `tests/event-fixtures.invalid.json` — ijobiy/salbiy fixturelar.
4. `scripts/test-event-contracts.sh` — contract test runner; `scripts/qa-run.sh` ichiga qo‘shildi.
5. Saga consumer uchun durable DLX va `saga.orchestrator.dlq` queue qo‘shildi. Noto‘g‘ri yoki handler xatosi bilan qaytgan xabar `basic_nack(requeue=false)` orqali DLQ'ga yo‘naltiriladi.

## Muhim audit topilmasi
Amaldagi publisherlar yagona event formatiga to‘liq moslashtirilmagan: ayrim consumerlar `data`, Search consumer esa `payload` maydonini kutadi. Shu sabab validator hozircha `data` yoki `payload` variantini qabul qiladi. Bu migratsiya davri uchun moslashuvchanlik, lekin yakuniy yagona format emas. Barcha publisher va consumerlarni bir xil envelope'ga o‘tkazish alohida migratsiya talab qiladi.

## Yetkazib berish semantikasi
- Outbox publisherlar persistent message va publisher confirm ishlatadi.
- Confirmdan keyin DB `published_at` yangilanishidan oldin process to‘xtasa, xabar qayta yuborilishi mumkin.
- Demak kafolat **at-least-once**; exactly-once emas.
- Consumerlar `event_id` bo‘yicha inbox dedupe'ni biznes side-effect bilan bitta DB transaction ichida bajarishi shart.
- Saga DLQ hozircha xatoli xabarlarni ajratadi. Avtomatik retry/backoff, max-attempt policy va DLQ replay operatori bu bosqichda qo‘shilmagan.

## Hali bajarilmagan integratsiyalar
- Catalog → Search uchun doimiy consumer worker va queue wiring to‘liq emas.
- WMS integration consumer faqat validate/log qiladi, biznes holatini o‘zgartirmaydi.
- Order/Payment/Fulfillment eventlari bo‘yicha barcha consumerlar bir xil inbox dedupe va event schema'ga o‘tkazilmagan.
- Retry exchange/TTL backoff, poison-message policy, replay UI/CLI va tracing correlation propagation to‘liq emas.
- Docker/RabbitMQ/MySQL runtime sinovi bajarilmadi (Docker CLI muhitda mavjud emas).

## Tekshiruv natijalari
`./scripts/qa-run.sh`:
- Go Gateway unit tests: PASS
- PHP syntax: PASS
- JavaScript syntax: PASS
- Shell syntax: PASS
- Event contract fixtures: PASS (2 valid accepted; invalid fixture rejected)
- Docker Compose: SKIP (Docker CLI unavailable)

Bu bosqich real biznes eventlari end-to-end ishlashini yoki production tayyorligini tasdiqlamaydi.
