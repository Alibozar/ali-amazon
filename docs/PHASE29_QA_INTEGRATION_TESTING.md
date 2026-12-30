# PHASE 29 — Automated QA & Integration Test Foundation

## Maqsad
Phase 28 dagi xavfsizlik va production-readiness talablarini takrorlanuvchi tekshiruvlarga aylantirish. Ushbu bosqich mavjud mikroservislar ishlashini taxmin qilmaydi: lokal statik/unit tekshiruvlar va Docker talab qiladigan runtime sinovlar alohida ko‘rsatiladi.

## Qo‘shilgan artefaktlar
- `api-gateway/internal/gateway/gateway_test.go`: Gateway marshrutlari, himoyalangan endpointda JWT yo‘qligi/noto‘g‘riligi, public health/readyz, security headerlar, OPTIONS, audience va permission tekshiruvlari.
- `scripts/qa-run.sh`: Go test, PHP lint, Admin Panel JavaScript sintaksisi, shell sintaksisi; Docker mavjud bo‘lsa Compose konfiguratsiyasini tekshiradi.
- `docs/PHASE29_QA_INTEGRATION_TESTING.md`: sinov doirasi, cheklovlar va keyingi integratsiya bosqichlari.

## Ishga tushirish
```bash
./scripts/qa-run.sh
```

## Sinov matritsasi

| Yo‘nalish | Tekshiruv | Holat |
|---|---|---|
| API Gateway | Route prefix va upstream mavjudligi | Unit test |
| API Gateway | JWT yo‘q/noto‘g‘ri bo‘lsa 401 | Unit test |
| API Gateway | Read permission mutation'ni ruxsat etmasligi | Unit test |
| API Gateway | Health/readyz va security headerlar | Unit test |
| API Gateway | Request body limit | Unit test |
| PHP xizmatlari | Barcha PHP fayllar sintaksisi | Static check |
| Admin Panel | JavaScript sintaksisi | Static check |
| Scripts | Bash sintaksisi | Static check |
| Compose | Birlashtirilgan Compose konfiguratsiyasi | Docker mavjud bo‘lsa |
| Checkout → Order → Saga → WMS → Payment → Fulfillment | Haqiqiy biznes jarayoni | BLOKLANGAN: to‘liq command/event adapterlari va test data kerak |
| Payment webhook | Imzo, dedupe, qayta yuborish | BLOKLANGAN: provider-signed fixture va runtime DB kerak |
| Return → Refund → Payment | Haqiqiy pul qaytarish | BLOKLANGAN: Payment refund adapteri yo‘q |
| Order → Seller Finance | Komissiya va ledger avtomatik yozilishi | BLOKLANGAN: ishonchli order event consumer yo‘q |
| Catalog → Search | Event orqali indeks yangilanishi | BLOKLANGAN: Search consumer/queue wiring to‘liq emas |
| Browser E2E | Admin Panel login va boshqaruv amallari | BLOKLANGAN: browser test runner va to‘liq API workflowlar kerak |

## Qabul mezonlari
1. `go test ./...` muvaffaqiyatli tugashi.
2. Barcha PHP fayllar `php -l` tekshiruvidan o‘tishi.
3. Admin Panel JavaScript fayllari `node --check` tekshiruvidan o‘tishi.
4. Shell skriptlar `bash -n` tekshiruvidan o‘tishi.
5. Docker mavjud muhitda Compose konfiguratsiyasi valid bo‘lishi.
6. Bloklangan end-to-end jarayonlar production-ready deb belgilanmasligi.

## Muhim xavfsizlik eslatmasi
Unit/static testlar mikroservislarning real ishlashini, ma’lumotlar bazasi migratsiyalarini, RabbitMQ event yetkazilishini yoki to‘lov provayderini tasdiqlamaydi. Docker runtime, real integratsiya va staging sinovlarisiz tizim production-ready emas. Bu bosqich hech qanday serverga deploy qilmaydi.
