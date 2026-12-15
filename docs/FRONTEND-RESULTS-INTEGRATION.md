# Natijalar moduli — frontend uchun to‘liq API qo‘llanmasi

Yangilangan sana: **2026-11-30**. Ushbu fayl amaldagi backend kodi asosida yozilgan. Frontend dasturchi shu fayl bilan Natijalar modulini ulashi mumkin.

## Mundarija

1. [Ulanish va yagona response formati](#ulanish)
2. [Endpointlar xaritasi](#endpointlar)
3. [Filtrlar, parametrlar va ularni URLga joylash](#filtrlar)
4. [Katalog va ruxsatlar](#katalog)
5. [Umumiy tahlil](#summary)
6. [Savollar tahlili va segmentlar](#savollar)
7. [Matnli javoblarni o‘qish](#matnlar)
8. [Javoblar ro‘yxati va pagination](#responses)
9. [Bitta javob tafsiloti](#detail)
10. [Hududiy tahlil va GeoJSON](#xarita)
11. [Eksportni oldindan ko‘rish va CSV yuklash](#eksport)
12. [Respondentda savol ko‘rsatilishini qayd etish](#display)
13. [Xatolar va bo‘sh holatlar](#xatolar)
14. [Tayyor fetch yordamchilari](#client)
15. [Ekranni ulash tartibi va qabul checklisti](#oqim)
16. [Eski URLlardan ko‘chish va mavjud chegaralar](#chegaralar)

Misollardagi `organization=17`, `survey_id=42`, `question=101`, `participation=90`, `region=8` va `local_area=81` — tushuntirish uchun. **Haqiqiy IDlarni o‘sha muhitning API javobidan oling.** Namuna IDlarini kodga qotirib yozmang. JSON misollari sintaktik jihatdan to‘liq; katalog va xaritadagi katta massivlarda faqat ayrim yozuvlar ko‘rsatilgan. Response maydonlari va hisoblash qoidalari amaldagi kontraktga mos.

<a id="ulanish"></a>
## 1. Ulanish va yagona response formati

### 1.1. Base URL va headerlar

`API_ORIGIN` — backend hosti, masalan `http://localhost:8000`. Hostga `/api/v1` qo‘shmang: u endpoint yo‘lining ichida bor.

Natijalar uchun asosiy yo‘l:

```text
/api/v1/business/organizations/{organization}/results
```

JSON so‘rovlari:

```http
GET /api/v1/business/organizations/17/results/summary HTTP/1.1
Host: localhost:8000
Accept: application/json
Authorization: Bearer <TOKEN>
```

- Barcha business Results endpointlari autentifikatsiya va tashkilot ruxsatini talab qiladi.
- **GET parametrlarini query stringda yuboring; GET body yubormang.**
- Yozuv yuboradigan POST uchun `Content-Type: application/json` ishlatiladi.
- Tokenni URLga qo‘shmang. Browser so‘roviga `Authorization` headeri orqali bering.
- Mavjud ulanish Sanctum Bearer token orqali ishlaydi; CSRF cookie olish login o‘rnini bosmaydi.

### 1.2. Muvaffaqiyatli JSON: har doim data

Bitta obyekt:

```json
{
  "data": {
    "survey_id": 42,
    "started_count": 4,
    "completed_count": 3
  }
}
```

Sahifalangan ro‘yxat:

```json
{
  "data": [],
  "links": {
    "first": "http://localhost:8000/api/v1/business/organizations/17/results/responses?page=1",
    "last": "http://localhost:8000/api/v1/business/organizations/17/results/responses?page=1",
    "prev": null,
    "next": null
  },
  "meta": {
    "current_page": 1,
    "from": null,
    "last_page": 1,
    "path": "http://localhost:8000/api/v1/business/organizations/17/results/responses",
    "per_page": 25,
    "to": null,
    "total": 0,
    "links": []
  }
}
```

Yuqoridagi ro‘yxat misoli envelope tuzilishini ko‘rsatadi; haqiqiy `meta.links` pagination tugmalari bilan to‘ladi. To‘liq misol 8-bo‘limda.

| Qism | Vazifasi |
| --- | --- |
| `data` | Endpointning asosiy natijasi. Bitta obyekt yoki ro‘yxat |
| `meta` | Faqat pagination bor javoblarda: jami son, sahifa va limit |
| `links` | Faqat pagination bor javoblarda: first/last/prev/next URLlari |

Har bir oddiy JSON endpointda frontend natijani `body.data` orqali o‘qiydi. Javob tafsiloti uchun endi `body.participation` ishlatilmaydi.

**Xatolar** loyihadagi yagona `error` envelope orqali va haqiqiy HTTP 4xx/5xx status bilan qaytadi. Muvaffaqiyatsizlik HTTP 200 ichidagi `success:false` bilan yashirilmaydi.

**Fayl/standart format istisnolari:** CSV endpointi `text/csv` fayl qaytaradi; geometry endpointi `application/geo+json` FeatureCollection qaytaradi. Ularni JSON `data` wrapperiga o‘ramaymiz. Xatolari baribir JSON `error` ko‘rinishida.

Bu loyiha kontrakti Laravel API Resources’ning [data wrapping va pagination konvensiyasiga](https://laravel.com/framework/docs/13.x/eloquent-resources#data-wrapping-and-pagination) mos. HTTP status va representation turi [RFC 9110](https://www.rfc-editor.org/rfc/rfc9110.html) semantikasiga muvofiq ishlatiladi; REST bitta majburiy JSON envelope nomini belgilamaydi.

### 1.3. Login va organization ID olish

Mavjud auth qismi bilan ishlayotgan frontend shu bosqichni qayta yaratishi shart emas. Auth endpointlari Natijalar modulidan tashqarida va ularning mavjud formati saqlangan.

```http
POST /api/v1/auth/login
Accept: application/json
Content-Type: application/json
```

```json
{
  "email": "owner@example.test",
  "password": "EXAMPLE_PASSWORD",
  "device_name": "business-web"
}
```

HTTP 200:

```json
{
  "user": {
    "id": 7,
    "name": "Misol foydalanuvchi",
    "email": "owner@example.test",
    "locale": "uz",
    "account_type": "business",
    "platform_role": "user",
    "status": "active",
    "created_at": "2026-11-01T09:00:00+00:00"
  },
  "token": "7|EXAMPLE_TOKEN"
}
```

Token misol uchun; haqiqiy token login javobidan olinadi. `device_name` ixtiyoriy, ko‘pi bilan 255 belgi.

Keyin:

```http
GET /api/v1/auth/me
Accept: application/json
Authorization: Bearer <TOKEN>
```

HTTP 200:

```json
{
  "user": {
    "id": 7,
    "name": "Misol foydalanuvchi",
    "email": "owner@example.test",
    "locale": "uz",
    "account_type": "business",
    "platform_role": "user",
    "status": "active",
    "created_at": "2026-11-01T09:00:00+00:00"
  },
  "organizations": [
    {
      "id": 17,
      "name": "Misol tashkilot",
      "inn": "123456789",
      "current_user_role": "owner"
    }
  ]
}
```

`organizations=[]` bo‘lsa foydalanuvchida tanlash uchun tashkilot yo‘q; Natijalar so‘rovini o‘ylab topilgan organization ID bilan yubormang.

<a id="endpointlar"></a>
## 2. Endpointlar xaritasi

Quyidagi jadvalda `R=/api/v1/business/organizations/{organization}/results`.

| Method | URL | Nima uchun | HTTP 200 body |
| --- | --- | --- | --- |
| GET | `R/catalogue` | Survey, hudud, savol, variant, toifalar va ruxsatlar | `{data: Catalogue}` |
| GET | `R/summary` | KPI, trend, auditoriya tarkibi | `{data: Summary}` |
| GET | `R/questions/{question}` | Savol statistikasi va segment taqqoslash | `{data: QuestionAggregate}` |
| GET | `R/questions/{question}/answers` | Matnli javoblar qidiruvi va pagination | `{data: TextAnswer[], meta, links}` |
| GET | `R/responses` | Respondent urinishlari ro‘yxati | `{data: ResponseRow[], meta, links}` |
| GET | `R/responses/{participation}` | Bitta urinishning barcha savollari va javoblari | `{data: ResponseDetail}` |
| GET | `R/geography` | Milliy yoki bitta hudud ichidagi agregatlar | `{data: GeographicReport}` |
| GET | `R/geometry` | Haqiqiy xarita chegaralari | GeoJSON, `data` wrappersiz |
| GET | `R/export-preview` | Eksport doirasi, soni va ustunlari | `{data: ExportPreview}` |
| GET | `R/export` | CSV faylni yuklash | CSV fayl |
| POST | `/api/v1/respondent/participations/{participation}/pages/{page}/display` | Savollar ekranda ko‘rsatilganini qayd etish | `{data:{recorded:true}}` |

Barcha GET amallari faqat o‘qiydi. Katalog importi yoki ma’lumot o‘zgartirish uchun frontend GET ishlatmaydi.

<a id="filtrlar"></a>
## 3. Filtrlar, parametrlar va ularni URLga joylash

### 3.1. Barcha hisobotlar uchun umumiy filtrlar

| Parametr | Tip / ruxsatli qiymat | Bo‘sh bo‘lsa | Izoh |
| --- | --- | --- | --- |
| `survey_id` | Musbat integer ID | Tashkilotdagi barcha surveylar | Savol tahlili, taqqoslash, savol bo‘yicha eksport uchun majburiy |
| `started_from` | `YYYY-MM-DD` | Ikkala sana yo‘q bo‘lsa barcha vaqt | `started_to` bilan birga yuboriladi |
| `started_to` | `YYYY-MM-DD` | Ikkala sana yo‘q bo‘lsa barcha vaqt | `started_from`dan oldin bo‘lishi mumkin emas |
| `timezone` | Faqat `Asia/Tashkent` | Shu vaqt zonasi | Ixtiyoriy |
| `statuses[]` | `in_progress`, `completed` | Ikkala holat | Ko‘pi bilan 2 ta, takrorlanmasin |
| `languages[]` | `uz`, `ru`, `en` | Barcha javob tillari | Ko‘pi bilan 3 ta, UI tilini o‘zgartirmaydi |
| `region_ids[]` | Katalog region IDsi yoki `unknown` | Hudud cheklovi yo‘q | Ko‘pi bilan 100 ta, takrorlanmasin |
| `local_area_ids[]` | Katalog local IDsi yoki `unknown` | Shahar/tuman cheklovi yo‘q | Tanlangan regionlarga mosligi tekshiriladi |
| `genders[]` | `female`, `male`, `unknown` | Cheklov yo‘q | Katalogdagi kodlarni ishlating |
| `age_groups[]` | `18-24`, `25-34`, `35-44`, `45-54`, `unknown` | Cheklov yo‘q | Kelajakda katalog kengayishi mumkin |
| `employments[]` | Katalogdagi kodlar yoki `unknown` | Cheklov yo‘q | Hozir katalog bo‘sh; ma’lum kasb kodlari mavjud emas |
| `income_bands[]` | Katalogdagi kodlar yoki `unknown` | Cheklov yo‘q | Hozir katalog bo‘sh |
| `device_types[]` | `mobile`, `desktop`, `tablet`, `unknown` | Cheklov yo‘q | Qurilma tasnifi |
| `channels[]` | `dialog_link`, `email`, `qr`, `unknown` | Cheklov yo‘q | Haqiqatan qayd etilgan kanal, mavjud bo‘lmasa null |
| `question_id` | Single/multiple-choice savol IDsi | Savol filtri yo‘q | Bitta survey tanlangan bo‘lsin |
| `option_ids[]` | Shu savolga tegishli musbat variant IDlari | Savol filtri faol emas | Ko‘pi bilan 100 ta, takrorlanmasin |
| `locale` | `uz`, `ru`, `en` | Survey default tili | Survey/savol/variant label tili |

Kodlar `categories` ichida **birlik** nom bilan keladi: `gender`, `age_group`, `employment`, `income_band`, `device_type`, `channel`. Query parametrlari jadvaldagidek **ko‘plikda** yuboriladi: `genders`, `age_groups`, `employments` va hokazo. `gender_ids` yoki `deviceType` kabi boshqa nomlar qabul qilinmaydi.

Region/local, option va kategoriya arraylarining har biri ko‘pi bilan 100 ta takrorlanmaydigan qiymat qabul qiladi.

UI’da bo‘sh tanlovni parametrni umuman yubormaslik orqali ifodalang. `statuses=all`, `survey_id=null`, `region_ids=all` kabi matnlarni yubormang. `unknown` — literal kod; u “cheklov yo‘q” degani emas, **ma’lumoti SQL NULL bo‘lgan yozuvlar** degani.

Bir maydon ichidagi qiymatlar **OR**, turli maydonlar **AND**:

```text
languages[0]=uz&languages[1]=ru&device_types[0]=mobile&age_groups[0]=25-34
```

Ma’nosi: (o‘zbekcha YOKI ruscha javob) VA mobil VA 25–34 yosh.

Savolning ko‘p tanlovli variant filtrida tanlangan variantlardan kamida bittasi mavjud bo‘lsa urinish mos keladi. `question_id` bor-u `option_ids` bo‘sh bo‘lsa filtr ishlamaydi. Variant boshqa savolga tegishli bo‘lsa HTTP 422 keladi.

### 3.2. Sana va til qoidalari

- Sanalar urinishning **boshlangan vaqti** bo‘yicha, Asia/Tashkentda olinadi.
- `2026-11-01`–`2026-11-30` butun ikki chekka kunni ham qamrab oladi.
- Backendda bu interval UTCda `[2026-10-31 19:00:00, 2026-11-30 19:00:00)` bo‘ladi.
- UI’dagi Oxirgi 7/30 kun bugunni o‘z ichiga oladi.
- Barcha vaqt tanlansa ikkala sana parametrini o‘chiring.
- `locale=ru` label tilini tanlaydi; `languages[0]=ru` ruscha to‘ldirilgan urinishlarni filtrlaydi.
- Hudud katalogidagi nomlar hozir o‘zbekcha; `locale` ularni ruscha/inglizchaga aylantirmaydi.

### 3.3. Faqat tegishli ekran uchun lokal parametrlar

| Parametr | Qiymat / limit | Qayerga ta’sir qiladi |
| --- | --- | --- |
| `catalogue_search` | string, 100 belgigacha | Katalogdagi hudud va savol qidiruvi; surveylar ro‘yxatini qidirmaydi |
| `trend_period` | `day` yoki `week`, default `day` | Summary trend guruhlanishi |
| `search` | string, 100 belgigacha | Response ID qidiruvi; summary/savol/xaritani filtrlamaydi |
| `sort` | `started_at` yoki `duration` | Responses ro‘yxati; default `started_at` |
| `direction` | `asc` yoki `desc` | Responses ro‘yxati; default `desc` |
| `page` | integer ≥1 | Sahifalangan ro‘yxatlar |
| `per_page` | integer 1–100, default 25 | Responses va matnli javoblar |
| `text_search` | string, 200 belgigacha | Faqat matnli javoblar ichida qidiradi |
| `segment_dimension` | 6-bo‘limdagi kod | Bitta savolda segmentlarni taqqoslaydi |
| `segment_values[]` | Aynan 2 ta har xil qiymat | `segment_dimension` bilan birga |
| `parent_id` | Katalog area IDsi | Catalogue yoki geografik drill-down |
| `metric` | `completed_count`, `completion_rate`, `option_share` | Faqat geografik hisobot; default completed_count |
| `metric_question_id` | Choice savol IDsi | `metric=option_share` uchun |
| `metric_option_id` | Shu savol variant IDsi | `metric=option_share` uchun |
| `geometry_level` | `region` yoki `local`, default `region` | GeoJSON qatlami |
| `export_type` | `responses` yoki `questions`, default responses | Eksport va preview |
| `format` | Faqat `csv` | Eksport va preview |
| `include_search` | Queryda `1` yoki `0` | Faqat response eksportida ID qidiruvini qo‘llash |

`include_search=true` o‘rniga queryda **`include_search=1`** yuboring. Umumiy filtr obyektiga lokal parametrlarni doim qo‘shib yurish shart emas; har endpointga keraklisini qo‘shing.

Qabul qilinmaydigan parametrlar e’tiborsiz qoldirilmaydi: HTTP 422 qaytadi. Masalan `metric=unknown` yoki `dateFrom=...` noto‘g‘ri.

<a id="katalog"></a>
## 4. GET catalogue — tanlovlar va ruxsatlar

**Vazifa:** survey select, hudud/shahar select, savollar/variantlar, demografik kodlar, til/qurilma/kanal tanlovlari va UI ruxsatlarini olish.

```http
GET /api/v1/business/organizations/17/results/catalogue?survey_id=42&locale=uz
Accept: application/json
Authorization: Bearer <TOKEN>
```

HTTP 200:

```json
{
  "data": {
    "surveys": [
      {
        "id": 42,
        "title": "Mijozlar fikri"
      }
    ],
    "areas": [
      {
        "id": 8,
        "parent_id": null,
        "parent_name": null,
        "code": "UZ14",
        "name": "Namangan viloyati",
        "level": "region",
        "geometry_id": "UZ14",
        "source": {
          "name": "OCHA COD-AB / HDX: Uzbekistan administrative boundaries",
          "url": "https://data.humdata.org/dataset/cod-ab-uzb",
          "version": "uzb_admbnda_2018b; reviewed January 2024",
          "license": "CC BY 3.0 IGO",
          "license_url": "https://creativecommons.org/licenses/by/3.0/igo/legalcode",
          "retrieved_at": "2026-11-30",
          "attribution": "OCHA; vetted by ITOS with funding from USAID; via Humanitarian Data Exchange"
        }
      },
      {
        "id": 81,
        "parent_id": 8,
        "parent_name": "Namangan viloyati",
        "code": "UZ14237",
        "name": "Chust tumani",
        "level": "local",
        "geometry_id": "UZ14237",
        "source": {
          "name": "OCHA COD-AB / HDX: Uzbekistan administrative boundaries",
          "url": "https://data.humdata.org/dataset/cod-ab-uzb",
          "version": "uzb_admbnda_2018b; reviewed January 2024",
          "license": "CC BY 3.0 IGO",
          "license_url": "https://creativecommons.org/licenses/by/3.0/igo/legalcode",
          "retrieved_at": "2026-11-30",
          "attribution": "OCHA; vetted by ITOS with funding from USAID; via Humanitarian Data Exchange"
        }
      }
    ],
    "questions": [
      {
        "id": 101,
        "type": "single_choice",
        "title": "Xizmatdan foydalanganmisiz?",
        "page_id": 11,
        "position": 1,
        "options": [
          {
            "id": 501,
            "label": "Ha"
          },
          {
            "id": 502,
            "label": "Yo‘q"
          }
        ]
      },
      {
        "id": 102,
        "type": "multiple_choice",
        "title": "Qaysi xizmatlardan foydalandingiz?",
        "page_id": 11,
        "position": 2,
        "options": [
          {
            "id": 601,
            "label": "Yetkazib berish"
          },
          {
            "id": 602,
            "label": "Qo‘llab-quvvatlash"
          }
        ]
      },
      {
        "id": 103,
        "type": "rating",
        "title": "Xizmatni baholang",
        "page_id": 12,
        "position": 1,
        "options": []
      },
      {
        "id": 104,
        "type": "short_text",
        "title": "Taklifingiz",
        "page_id": 12,
        "position": 2,
        "options": []
      },
      {
        "id": 105,
        "type": "long_text",
        "title": "Qo‘shimcha izoh",
        "page_id": 12,
        "position": 3,
        "options": []
      }
    ],
    "languages": [
      "uz",
      "ru",
      "en"
    ],
    "categories": {
      "gender": [
        "female",
        "male"
      ],
      "age_group": [
        "18-24",
        "25-34",
        "35-44",
        "45-54"
      ],
      "employment": [],
      "income_band": [],
      "device_type": [
        "mobile",
        "desktop",
        "tablet"
      ],
      "channel": [
        "dialog_link",
        "email",
        "qr"
      ]
    },
    "unknown_value": "unknown",
    "availability": {
      "areas": true,
      "employment": false,
      "income_band": false,
      "nps": false,
      "matrix": false
    },
    "capabilities": {
      "viewResults": true,
      "viewResponses": true,
      "exportResponses": true,
      "exportResults": true
    }
  }
}
```

Bu misolda area va survey massivlari qisqartirilgan. Haqiqiy import qilingan katalog ko‘proq yozuv qaytaradi. `source` qo‘shimcha provenance maydonlarini, jumladan hashlarni ham saqlashi mumkin; frontend ularni rad etmasin.

| Maydon | Frontend nima qiladi |
| --- | --- |
| `data.surveys` | Shu organizationga tegishli surveylarni selectga joylaydi |
| `data.areas` | `id` bilan filter yuboradi; `parent_id` orqali bog‘laydi |
| `data.questions` | Sahifa va savol tartibidagi savol select/ro‘yxati; har birida options |
| `data.categories` | Kodlarni lokal i18n labelga aylantiradi; qiymat sifatida kod yuboradi |
| `data.unknown_value` | “Ko‘rsatilmagan” tanlovining backend qiymati |
| `data.availability` | Katalog/imkoniyat mavjudligini ko‘rsatadi |
| `data.capabilities` | Tab va amallarga ruxsat |

`survey_id`siz `questions=[]` keladi. Savollar analizini ochishdan oldin survey tanlating.

Hudud ichidagi local katalog:

```http
GET /api/v1/business/organizations/17/results/catalogue?parent_id=8
```

Umumiy katalogdan shahar/tuman qidirish:

```http
GET /api/v1/business/organizations/17/results/catalogue?catalogue_search=Chust
```

`parent_id`siz areas barcha darajalarni o‘z ichiga olishi mumkin. Regionlar uchun `level==="region"`, shahar/tumanlar uchun `level==="local"` orqali ajrating. Bir xil nomlar yonida `parent_name`ni ko‘rsating. `parent_id` berilganda faqat bevosita bolalari keladi.

Ruxsatlar:

| Capability | UI |
| --- | --- |
| `viewResults` | Umumiy tahlil, savol agregatlari va xarita |
| `viewResponses` | Responses tab, detail, ochiq matnli javoblar |
| `exportResponses` | Individual response CSV |
| `exportResults` | Savollar bo‘yicha agregat CSV |

Ruxsatni UI’da tekshirish backend tekshiruvini almashtirmaydi. So‘rovda ruxsat yo‘q bo‘lsa 403 keladi.

<a id="summary"></a>
## 5. GET summary — Umumiy tahlil

**Vazifa:** KPI kartalar, javoblar trendi, auditoriya taqsimoti va qo‘shimcha bloklar mavjudligini olish.

```http
GET /api/v1/business/organizations/17/results/summary?survey_id=42&started_from=2026-11-29&started_to=2026-11-30&trend_period=day
Accept: application/json
Authorization: Bearer <TOKEN>
```

HTTP 200:

```json
{
  "data": {
    "survey_id": 42,
    "started_count": 4,
    "completed_count": 3,
    "in_progress_count": 1,
    "completion_rate": 75,
    "completion_rate_reason": null,
    "average_duration_seconds": 266,
    "trend": {
      "period": "day",
      "timezone": "Asia/Tashkent",
      "data": [
        {
          "date": "2026-11-29",
          "started_count": 1,
          "completed_count": 1
        },
        {
          "date": "2026-11-30",
          "started_count": 3,
          "completed_count": 2
        }
      ]
    },
    "audience": {
      "region_id": [
        {
          "value": 8,
          "count": 2,
          "denominator": 3,
          "percentage": 66.66666666666666
        },
        {
          "value": "unknown",
          "count": 1,
          "denominator": 3,
          "percentage": 33.33333333333333
        }
      ],
      "age_group": [
        {
          "value": "25-34",
          "count": 2,
          "denominator": 3,
          "percentage": 66.66666666666666
        },
        {
          "value": "unknown",
          "count": 1,
          "denominator": 3,
          "percentage": 33.33333333333333
        }
      ],
      "gender": [
        {
          "value": "female",
          "count": 1,
          "denominator": 3,
          "percentage": 33.33333333333333
        },
        {
          "value": "male",
          "count": 2,
          "denominator": 3,
          "percentage": 66.66666666666666
        }
      ],
      "device_type": [
        {
          "value": "mobile",
          "count": 2,
          "denominator": 3,
          "percentage": 66.66666666666666
        },
        {
          "value": "desktop",
          "count": 1,
          "denominator": 3,
          "percentage": 33.33333333333333
        }
      ]
    },
    "target": {
      "available": false,
      "reason": "TARGET_NOT_CONFIGURED"
    },
    "quotas": {
      "available": false,
      "reason": "QUOTAS_NOT_CONFIGURED"
    },
    "drop_off": {
      "available": false,
      "reason": "ABANDONMENT_NOT_RECORDED",
      "data": []
    }
  }
}
```

| Maydon | Ma’nosi |
| --- | --- |
| `started_count` | Umumiy filtrlarga mos barcha boshlangan urinishlar, yakunlaganlar ham shu hisobda |
| `completed_count` | Shu doirada yakunlanganlar |
| `in_progress_count` | Boshlangan, hali yakunlanmaganlar |
| `completion_rate` | completed / started ×100 yoki null |
| `completion_rate_reason` | Hisoblab bo‘lmaslik sababi yoki null |
| `average_duration_seconds` | Yakunlangan, to‘g‘ri davomiyligi bor urinishlarning o‘rtachasi |
| `trend.data[]` | Sana bucketlari va har bucketdagi started/completed soni |
| `audience` | Faqat filtrlangan **yakunlangan** urinishlar tarkibi |
| `target/quotas/drop_off` | Mavjudlik flagi va sababi |

Foiz serverdan **0–100** oralig‘idagi son sifatida keladi. `75`ni yana 100 ga ko‘paytirmang.

`trend_period=week` bo‘lsa bucket dushanbadan boshlanadi. Ikkala trend chizig‘i ham urinish boshlangan kunga/haftaga tegishli: bugun boshlanib ertaga yakunlangan urinish ikkala hisobda ham bugungi bucketga kiradi. Bo‘sh bucketlar 0 bilan to‘ladi; butun doirada ma’lumot bo‘lmasa `trend.data=[]` bo‘ladi. Sana berilmasa birinchi va oxirgi mos start oralig‘i olinadi.

`audience.region_id[].value` region IDsi bo‘lishi mumkin: nomini katalogdagi `areas.id` orqali toping. `unknown` uchun “Ko‘rsatilmagan” yozing. Har qatorning foiz maxraji `denominator`da berilgan.

Faqat yakunlanganlar filtri:

```http
GET /api/v1/business/organizations/17/results/summary?survey_id=42&statuses[0]=completed
```

Response’dagi asosiy qiymatlar: `started_count=3`, `completed_count=3`, `completion_rate=null`, `completion_rate_reason="ALL_STATUSES_REQUIRED"`. Frontend 100% ko‘rsatmasin; “Darajani ko‘rish uchun barcha holatlarni tanlang” yozsin.

Hech narsa topilmasa to‘liq struktura saqlanadi:

```json
{
  "data": {
    "survey_id": 42,
    "started_count": 0,
    "completed_count": 0,
    "in_progress_count": 0,
    "completion_rate": null,
    "completion_rate_reason": "NO_DATA",
    "average_duration_seconds": null,
    "trend": {
      "period": "day",
      "timezone": "Asia/Tashkent",
      "data": []
    },
    "audience": {
      "region_id": [],
      "age_group": [],
      "gender": [],
      "device_type": []
    },
    "target": {
      "available": false,
      "reason": "TARGET_NOT_CONFIGURED"
    },
    "quotas": {
      "available": false,
      "reason": "QUOTAS_NOT_CONFIGURED"
    },
    "drop_off": {
      "available": false,
      "reason": "ABANDONMENT_NOT_RECORDED",
      "data": []
    }
  }
}
```

`null`ni 0 qilib almashtirmang. Masalan `completion_rate=0` — haqiqiy 0%; `completion_rate=null` — hisoblash imkoni yo‘q.

Hozir `target.available`, `quotas.available`, `drop_off.available` false. Bu HTTP xatosi emas. Tegishli blokni yashiring yoki ma’lumot mavjud emasligini ko‘rsating. In-progress urinishni “chiqib ketgan” deb hisoblamang.

<a id="savollar"></a>
## 6. GET questions/{question} — savollar tahlili

Bitta survey tanlanishi majburiy. `{question}` — savol IDsi; URLdagi IDni `question_id` filtri bilan adashtirmang: `question_id` umumiy javob filtri uchun, `{question}` esa ayni tahlil qilinayotgan savol.

### 6.1. Single choice

```http
GET /api/v1/business/organizations/17/results/questions/101?survey_id=42&locale=uz
```

HTTP 200:

```json
{
  "data": {
    "question_id": 101,
    "type": "single_choice",
    "title": "Xizmatdan foydalanganmisiz?",
    "total_responses": 4,
    "denominator": 4,
    "states": {
      "shown": 4,
      "answered": 4,
      "shown_answered": 4,
      "unanswered": 0,
      "skipped": 0,
      "not_reached": 0,
      "unknown": 0
    },
    "distribution": [
      {
        "option_id": 501,
        "label": "Ha",
        "count": 3,
        "denominator": 4,
        "percentage": 75
      },
      {
        "option_id": 502,
        "label": "Yo‘q",
        "count": 1,
        "denominator": 4,
        "percentage": 25
      }
    ],
    "multiple_selections": false
  }
}
```

Diagramma `data.distribution`dan quriladi. `count` variantni tanlaganlar soni, `denominator` shu savolga amaldagi javobi bor urinishlar soni. Butun surveyda boshlanganlar sonini foiz maxraji sifatida ishlatmang.

### 6.2. Multiple choice

```http
GET /api/v1/business/organizations/17/results/questions/102?survey_id=42
```

HTTP 200:

```json
{
  "data": {
    "question_id": 102,
    "type": "multiple_choice",
    "title": "Qaysi xizmatlardan foydalandingiz?",
    "total_responses": 2,
    "denominator": 2,
    "states": {
      "shown": 3,
      "answered": 2,
      "shown_answered": 2,
      "unanswered": 1,
      "skipped": 0,
      "not_reached": 1,
      "unknown": 0
    },
    "distribution": [
      {
        "option_id": 601,
        "label": "Yetkazib berish",
        "count": 2,
        "denominator": 2,
        "percentage": 100
      },
      {
        "option_id": 602,
        "label": "Qo‘llab-quvvatlash",
        "count": 1,
        "denominator": 2,
        "percentage": 50
      }
    ],
    "multiple_selections": true
  }
}
```

100% + 50% = 150% bo‘lishi to‘g‘ri: bir urinish bir nechta variantni tanlagan. Foizlarni majburan 100%ga normallashtirmang.

### 6.3. Rating

```http
GET /api/v1/business/organizations/17/results/questions/103?survey_id=42
```

Quyidagi misolda shkala 0–5, javoblar 0, 4 va 5:

```json
{
  "data": {
    "question_id": 103,
    "type": "rating",
    "title": "Xizmatni baholang",
    "total_responses": 3,
    "denominator": 3,
    "states": {
      "shown": 3,
      "answered": 3,
      "shown_answered": 3,
      "unanswered": 0,
      "skipped": 0,
      "not_reached": 1,
      "unknown": 0
    },
    "average": 3,
    "distribution": [
      {
        "rating": 0,
        "count": 1,
        "denominator": 3,
        "percentage": 33.333333333333336
      },
      {
        "rating": 1,
        "count": 0,
        "denominator": 3,
        "percentage": 0
      },
      {
        "rating": 2,
        "count": 0,
        "denominator": 3,
        "percentage": 0
      },
      {
        "rating": 3,
        "count": 0,
        "denominator": 3,
        "percentage": 0
      },
      {
        "rating": 4,
        "count": 1,
        "denominator": 3,
        "percentage": 33.333333333333336
      },
      {
        "rating": 5,
        "count": 1,
        "denominator": 3,
        "percentage": 33.333333333333336
      }
    ]
  }
}
```

- `average` — shu savolning o‘rtacha bahosi; 0 ham haqiqiy baho.
- `distribution` konfiguratsiyadagi barcha ballarni, shu jumladan count=0 ballarni beradi.
- Javob bo‘lmasa `average=null` va foizlar null.
- Shkala chegaralarini distributiondagi rating qiymatlaridan bilish mumkin.
- Ratingdan avtomatik NPS hisoblamang; NPS turi hozir mavjud emas.

### 6.4. Short/long text agregati

```http
GET /api/v1/business/organizations/17/results/questions/104?survey_id=42
```

HTTP 200:

```json
{
  "data": {
    "question_id": 104,
    "type": "short_text",
    "title": "Taklifingiz",
    "total_responses": 1,
    "denominator": 1,
    "states": {
      "shown": 3,
      "answered": 1,
      "shown_answered": 1,
      "unanswered": 2,
      "skipped": 0,
      "not_reached": 1,
      "unknown": 0
    },
    "text_access": true
  }
}
```

Bu endpoint matnlarning o‘zini qaytarmaydi. `text_access=true` bo‘lsa 7-bo‘limdagi paginated endpointni chaqiring. Ruxsat yo‘q bo‘lsa `text_access=false`; faqat son ko‘rsatiladi. `long_text` ham shu shaklda ishlaydi, faqat type farq qiladi.

### 6.5. states maydonlarini to‘g‘ri o‘qish

| Maydon | Ta’rif |
| --- | --- |
| `shown` | Backendda frontend ko‘rsatganini tasdiqlagan va hozirgi yo‘lga tegishli savollar |
| `answered` | Amaldagi javobi bor urinishlar; eski noma’lum display tarixli javoblar ham kirishi mumkin |
| `shown_answered` | Ham shown, ham answered bo‘lgan urinishlar |
| `unanswered` | shown − shown_answered |
| `skipped` | Saqlangan mantiq holati bu savol o‘tkazilganini tasdiqlaydi |
| `not_reached` | Savolgacha yetib kelmagan |
| `unknown` | Ko‘rsatilish tarixi uchun yetarli dalil yo‘q |

`shown` va `answered`ni alohida guruh sifatida qo‘shib jami chiqarmang: ular kesishadi. Display holatlari jami `shown+skipped+not_reached+unknown`. `answered` shu holatlardan mustaqil javob mavjudligi ko‘rsatkichi.

Oldingi javob o‘zgarib savol yashirilsa, bekor bo‘lgan javob statistikaga, variant filtriga va eksportga kirmaydi. Frontend mantiqni qayta hisoblab tarix yasamaydi.

### 6.6. Segmentlarni taqqoslash

```http
GET /api/v1/business/organizations/17/results/questions/101?survey_id=42&segment_dimension=device_type&segment_values[0]=mobile&segment_values[1]=desktop
```

Oddiy savol agregatining barcha maydonlari saqlanib, `data.comparison` qo‘shiladi. Quyida comparison qo‘shilgan to‘liq JSON response ko‘rsatilgan:

```json
{
  "data": {
    "question_id": 101,
    "type": "single_choice",
    "title": "Xizmatdan foydalanganmisiz?",
    "total_responses": 4,
    "denominator": 4,
    "states": {
      "shown": 4,
      "answered": 4,
      "shown_answered": 4,
      "unanswered": 0,
      "skipped": 0,
      "not_reached": 0,
      "unknown": 0
    },
    "distribution": [
      {
        "option_id": 501,
        "label": "Ha",
        "count": 3,
        "denominator": 4,
        "percentage": 75
      },
      {
        "option_id": 502,
        "label": "Yo‘q",
        "count": 1,
        "denominator": 4,
        "percentage": 25
      }
    ],
    "multiple_selections": false,
    "comparison": {
      "dimension": "device_type",
      "segments": [
        {
          "value": "mobile",
          "reason": null,
          "result": {
            "question_id": 101,
            "type": "single_choice",
            "title": "Xizmatdan foydalanganmisiz?",
            "total_responses": 3,
            "denominator": 3,
            "states": {
              "shown": 3,
              "answered": 3,
              "shown_answered": 3,
              "unanswered": 0,
              "skipped": 0,
              "not_reached": 0,
              "unknown": 0
            },
            "distribution": [
              {
                "option_id": 501,
                "label": "Ha",
                "count": 3,
                "denominator": 3,
                "percentage": 100
              },
              {
                "option_id": 502,
                "label": "Yo‘q",
                "count": 0,
                "denominator": 3,
                "percentage": 0
              }
            ],
            "multiple_selections": false
          }
        },
        {
          "value": "desktop",
          "reason": null,
          "result": {
            "question_id": 101,
            "type": "single_choice",
            "title": "Xizmatdan foydalanganmisiz?",
            "total_responses": 1,
            "denominator": 1,
            "states": {
              "shown": 1,
              "answered": 1,
              "shown_answered": 1,
              "unanswered": 0,
              "skipped": 0,
              "not_reached": 0,
              "unknown": 0
            },
            "distribution": [
              {
                "option_id": 501,
                "label": "Ha",
                "count": 0,
                "denominator": 1,
                "percentage": 0
              },
              {
                "option_id": 502,
                "label": "Yo‘q",
                "count": 1,
                "denominator": 1,
                "percentage": 100
              }
            ],
            "multiple_selections": false
          }
        }
      ],
      "differences": [
        {
          "option_id": 501,
          "rating": null,
          "percentage_points": 100
        },
        {
          "option_id": 502,
          "rating": null,
          "percentage_points": -100
        }
      ]
    }
  }
}
```

Ruxsatli dimensionlar: `region_id`, `local_area_id`, `gender`, `age_group`, `employment`, `income_band`, `device_type`, `channel`, `locale`. Qiymatlar shu dimensionning katalogidan olinadi; `region_id/local_area_id` uchun area ID, `locale` uchun uz/ru/en.

- Aynan ikkita har xil qiymat yuboring.
- Har segment o‘z maxraji bilan hisoblanadi.
- `percentage_points` — birinchi segment foizi minus ikkinchi segment foizi.
- Bir segmentda javob bo‘lmasa `differences=[]`; nol maxrajni 0% deb talqin qilmang.
- Umumiy filtr shu dimension qiymatini chiqarib tashlasa segment `reason="EXCLUDED_BY_FILTER"` va `result=null` bilan keladi.
- Masalan `device_types[0]=mobile` turganda desktop segmenti uchun umumiy filtr yashirincha o‘zgarmaydi.
- Text savollarda comparison hisoblanmaydi; avtomatik sentiment yo‘q.

<a id="matnlar"></a>
## 7. GET questions/{question}/answers — matnlar

**Vazifa:** short_text/long_text javoblarini qidirish va sahifalash. `viewResponses` talab qilinadi.

```http
GET /api/v1/business/organizations/17/results/questions/104/answers?survey_id=42&text_search=tezlashtiring&per_page=25&page=1
```

HTTP 200:

```json
{
  "data": [
    {
      "response_id": "JAV-0090",
      "text": "Yetkazib berishni tezlashtiring."
    }
  ],
  "links": {
    "first": "http://localhost:8000/api/v1/business/organizations/17/results/questions/104/answers?survey_id=42&text_search=tezlashtiring&per_page=25&page=1",
    "last": "http://localhost:8000/api/v1/business/organizations/17/results/questions/104/answers?survey_id=42&text_search=tezlashtiring&per_page=25&page=1",
    "prev": null,
    "next": null
  },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 1,
    "links": [
      {
        "url": null,
        "label": "&laquo; Previous",
        "page": null,
        "active": false
      },
      {
        "url": "http://localhost:8000/api/v1/business/organizations/17/results/questions/104/answers?survey_id=42&text_search=tezlashtiring&per_page=25&page=1",
        "label": "1",
        "page": 1,
        "active": true
      },
      {
        "url": null,
        "label": "Next &raquo;",
        "page": null,
        "active": false
      }
    ],
    "path": "http://localhost:8000/api/v1/business/organizations/17/results/questions/104/answers",
    "per_page": 25,
    "to": 1,
    "total": 1
  }
}
```

`text_search` registrdan mustaqil literal substring qidiradi. `"0"` ham qidiriladigan haqiqiy matn. HTML qaytsa oddiy matn sifatida render qiling; respondent HTMLini bajarmang.

`data` ichida faqat `response_id` va `text` bor. Bu yerda numeric participation ID yo‘q; detailni ochish uchun asosiy Responses ro‘yxatidagi numeric `id`dan foydalaning. `JAV-...`ni backend URLiga aynan shunday qo‘yib yubormang.

<a id="responses"></a>
## 8. GET responses — jadval va pagination

**Vazifa:** urinishlarni ko‘rsatish, ID bo‘yicha qidirish, vaqt bo‘yicha saralash va sahifalash.

```http
GET /api/v1/business/organizations/17/results/responses?survey_id=42&sort=duration&direction=asc&per_page=1&page=1
```

HTTP 200:

```json
{
  "data": [
    {
      "id": 90,
      "response_id": "JAV-0090",
      "survey_id": 42,
      "survey_title": "Mijozlar fikri",
      "locale": "uz",
      "status": "completed",
      "started_at": "2026-11-30T09:00:00+00:00",
      "completed_at": "2026-11-30T09:04:26+00:00",
      "duration_seconds": 266,
      "timezone": "Asia/Tashkent",
      "region_id": 8,
      "region": "Namangan viloyati",
      "local_area_id": 81,
      "local_area": "Chust tumani",
      "device_type": "mobile",
      "channel": null
    }
  ],
  "links": {
    "first": "http://localhost:8000/api/v1/business/organizations/17/results/responses?survey_id=42&per_page=1&sort=duration&direction=asc&page=1",
    "last": "http://localhost:8000/api/v1/business/organizations/17/results/responses?survey_id=42&per_page=1&sort=duration&direction=asc&page=4",
    "prev": null,
    "next": "http://localhost:8000/api/v1/business/organizations/17/results/responses?survey_id=42&per_page=1&sort=duration&direction=asc&page=2"
  },
  "meta": {
    "current_page": 1,
    "from": 1,
    "last_page": 4,
    "links": [
      {
        "url": null,
        "label": "&laquo; Previous",
        "page": null,
        "active": false
      },
      {
        "url": "http://localhost:8000/api/v1/business/organizations/17/results/responses?survey_id=42&per_page=1&sort=duration&direction=asc&page=1",
        "label": "1",
        "page": 1,
        "active": true
      },
      {
        "url": "http://localhost:8000/api/v1/business/organizations/17/results/responses?survey_id=42&per_page=1&sort=duration&direction=asc&page=2",
        "label": "2",
        "page": 2,
        "active": false
      },
      {
        "url": "http://localhost:8000/api/v1/business/organizations/17/results/responses?survey_id=42&per_page=1&sort=duration&direction=asc&page=3",
        "label": "3",
        "page": 3,
        "active": false
      },
      {
        "url": "http://localhost:8000/api/v1/business/organizations/17/results/responses?survey_id=42&per_page=1&sort=duration&direction=asc&page=4",
        "label": "4",
        "page": 4,
        "active": false
      },
      {
        "url": "http://localhost:8000/api/v1/business/organizations/17/results/responses?survey_id=42&per_page=1&sort=duration&direction=asc&page=2",
        "label": "Next &raquo;",
        "page": 2,
        "active": false
      }
    ],
    "path": "http://localhost:8000/api/v1/business/organizations/17/results/responses",
    "per_page": 1,
    "to": 1,
    "total": 4
  }
}
```

Bu misolda 4 ta mos urinish bor; per_page=1 bo‘lgani uchun birinchi sahifada bitta yozuv qaytdi.

| Row maydoni | Tip | UI’dagi vazifa |
| --- | --- | --- |
| `id` | number | Detail URL uchun numeric participation ID |
| `response_id` | string | Jadvaldagi identifikator, masalan JAV-0090 |
| `survey_id` | number | Surveyga tegishliligi |
| `survey_title` | string | Barcha surveylar rejimida alohida ustun |
| `locale` | uz/ru/en | Javob berilgan til |
| `status` | in_progress/completed | Yakunlanmagan/Yakunlangan |
| `started_at` | ISO datetime | Sana/vaqt; Asia/Tashkentda formatlang |
| `completed_at` | ISO datetime yoki null | Yakunlangan vaqt |
| `duration_seconds` | number yoki null | Davomiylik; yo‘q bo‘lsa — |
| `timezone` | string | Asia/Tashkent |
| `region_id/local_area_id` | number yoki null | Katalog IDlari |
| `region/local_area` | string yoki null | O‘qiladigan hudud nomlari |
| `device_type/channel` | kod yoki null | Qo‘shimcha ustunlar |

Ism, email, telefon va account user_id qaytmaydi. Ularni ushbu payload ichidan kutmang.

Default per_page=25, maksimal 100. Default saralash started_at desc, keyin id desc. Duration saralash raqamli; null yoki noto‘g‘ri davomiylik qiymati har ikki yo‘nalishda oxirida. Faol urinish uchun o‘tayotgan vaqt taxmin qilib `duration_seconds`ga qo‘shilmaydi.

Qidiruv:

```http
GET /api/v1/business/organizations/17/results/responses?survey_id=42&search=JAV-0090
GET /api/v1/business/organizations/17/results/responses?survey_id=42&search=0090
```

Registrdan mustaqil to‘liq/qisman label yoki raqamli qism bilan qidirish mumkin. Qidiruv faqat jadvalga ta’sir qiladi.

Pagination:

- Jami mos yozuvlar `meta.total`da, `data.length`da emas.
- Joriy sahifa `meta.current_page`, oxirgisi `meta.last_page`.
- `links.next=null` bo‘lsa keyingi sahifa yo‘q.
- `meta.links` — sahifa tugmalari. Label matniga qarab biznes mantiq yozmang; `page` yoki URLdan foydalaning.
- Backend yaratgan pagination URLlari joriy query filtrlarini saqlaydi.
- UI filtr/qidiruv/saralash o‘zgarganda page=1ga qaytsin.
- O‘z request builderingiz bilan page o‘zgartirsangiz qolgan applied filtrlarni ham yuboring.
- Bo‘sh sahifa: `data=[]`, `meta.total=0`, `meta.from=null`, `meta.to=null`. Bu HTTP 200.

<a id="detail"></a>
## 9. GET responses/{participation} — bitta javob

**Vazifa:** jadval qatorini bosganda yon panel/modalni to‘ldirish. `viewResponses` talab qilinadi.

```http
GET /api/v1/business/organizations/17/results/responses/90?survey_id=42
```

`survey_id` ixtiyoriy, yuborilsa shu surveyga tegishliligi ham tekshiriladi. URLdagi `90` numeric `row.id`; `JAV-0090` label emas.

HTTP 200:

```json
{
  "data": {
    "id": 90,
    "response_id": "JAV-0090",
    "survey_id": 42,
    "survey_title": "Mijozlar fikri",
    "locale": "uz",
    "status": "completed",
    "started_at": "2026-11-30T09:00:00+00:00",
    "completed_at": "2026-11-30T09:04:26+00:00",
    "duration_seconds": 266,
    "timezone": "Asia/Tashkent",
    "region_id": 8,
    "region": "Namangan viloyati",
    "local_area_id": 81,
    "local_area": "Chust tumani",
    "device_type": "mobile",
    "channel": null,
    "answers": [
      {
        "question_id": 101,
        "page_id": 11,
        "position": 1,
        "question_title": "Xizmatdan foydalanganmisiz?",
        "type": "single_choice",
        "display_state": "shown",
        "answer_state": "answered",
        "text_value": null,
        "number_value": null,
        "selected_options": [
          {
            "id": 501,
            "label": "Ha"
          }
        ]
      },
      {
        "question_id": 102,
        "page_id": 11,
        "position": 2,
        "question_title": "Qaysi xizmatlardan foydalandingiz?",
        "type": "multiple_choice",
        "display_state": "shown",
        "answer_state": "answered",
        "text_value": null,
        "number_value": null,
        "selected_options": [
          {
            "id": 601,
            "label": "Yetkazib berish"
          },
          {
            "id": 602,
            "label": "Qo‘llab-quvvatlash"
          }
        ]
      },
      {
        "question_id": 103,
        "page_id": 12,
        "position": 1,
        "question_title": "Xizmatni baholang",
        "type": "rating",
        "display_state": "shown",
        "answer_state": "answered",
        "text_value": null,
        "number_value": 4,
        "selected_options": []
      },
      {
        "question_id": 104,
        "page_id": 12,
        "position": 2,
        "question_title": "Taklifingiz",
        "type": "short_text",
        "display_state": "shown",
        "answer_state": "answered",
        "text_value": "Yetkazib berishni tezlashtiring.",
        "number_value": null,
        "selected_options": []
      },
      {
        "question_id": 105,
        "page_id": 12,
        "position": 3,
        "question_title": "Qo‘shimcha izoh",
        "type": "long_text",
        "display_state": "skipped",
        "answer_state": "skipped",
        "text_value": null,
        "number_value": null,
        "selected_options": []
      }
    ]
  }
}
```

Rootda `participation` yo‘q. `body.data` — row maydonlari va `answers`.

Barcha savollar sahifa/savol tartibida qaytadi. `position` sahifa ichidagi tartib; sahifalar ketma-ketligi `answers` massivida allaqachon to‘g‘ri berilgan. Faqat position bo‘yicha global qayta sort qilmang.

| Savol turi | Qaysi qiymatni ko‘rsatish |
| --- | --- |
| single_choice | `selected_options[0].label` |
| multiple_choice | `selected_options[].label`, chip yoki ro‘yxat |
| rating | `number_value`, 0ni ham ko‘rsating |
| short_text / long_text | `text_value`, oddiy matn |

`display_state`: shown/skipped/not_reached/unknown. `answer_state`: answered/unanswered/skipped/not_reached/unknown.

UI matnlari:

| answer_state | Matn |
| --- | --- |
| answered | Tipga mos haqiqiy qiymat |
| unanswered | Javob berilmagan |
| skipped | Mantiq sababli ko‘rsatilmagan |
| not_reached | Savolgacha yetib kelmagan |
| unknown | Holati noma’lum |

Eski display tarixi noma’lum bo‘lsa `display_state=unknown` va mavjud javob uchun `answer_state=answered` bo‘lishi mumkin. Bu ziddiyat emas.

Detail savol/variant matnlari **participation locale**da keladi. `locale` querysi bu tarixiy javob matnlarini boshqa tilga almashtirmaydi; rowdagi survey_title display localega moslanishi mumkin.

Detail rating sozlamalari/min/maxni bermaydi. Shkala kerak bo‘lsa o‘sha savolning aggregate distributionidan yoki mavjud survey metadatasidan oling; barcha ratingni “/10” deb taxmin qilmang.

Panel yopilganda jadval filtri, qidiruvi, sort, page, scroll va fokus saqlansin. Javobni bu endpoint orqali tahrirlash yo‘q.


<a id="xarita"></a>
## 10. Hududiy tahlil va xarita geometriyasi

### 10.1. GET geography — milliy ko‘rinish

```http
GET /api/v1/business/organizations/17/results/geography?survey_id=42&metric=completed_count
```

HTTP 200:

```json
{
  "data": {
    "metric": "completed_count",
    "available": true,
    "reason": null,
    "unit": "count",
    "parent_id": null,
    "areas": [
      {
        "started_count": 3,
        "completed_count": 2,
        "numerator": 2,
        "denominator": 3,
        "value": 2,
        "completion_rate": 66.66666666666666,
        "data_state": "AVAILABLE",
        "low_sample": false,
        "id": 8,
        "parent_id": null,
        "code": "UZ14",
        "name": "Namangan viloyati",
        "geometry_id": "UZ14",
        "source": {
          "name": "OCHA COD-AB / HDX: Uzbekistan administrative boundaries",
          "url": "https://data.humdata.org/dataset/cod-ab-uzb",
          "version": "uzb_admbnda_2018b; reviewed January 2024",
          "license": "CC BY 3.0 IGO",
          "license_url": "https://creativecommons.org/licenses/by/3.0/igo/legalcode",
          "retrieved_at": "2026-11-30",
          "attribution": "OCHA; vetted by ITOS with funding from USAID; via Humanitarian Data Exchange"
        }
      }
    ],
    "total": {
      "started_count": 4,
      "completed_count": 3,
      "numerator": 3,
      "denominator": 4,
      "value": 3,
      "completion_rate": 75,
      "data_state": "AVAILABLE",
      "low_sample": false
    },
    "unknown": {
      "started_count": 1,
      "completed_count": 1,
      "numerator": 1,
      "denominator": 1,
      "value": 1,
      "completion_rate": 100,
      "data_state": "AVAILABLE",
      "low_sample": false
    },
    "points": [],
    "points_reason": "PUBLIC_PLACE_DATA_NOT_RECORDED",
    "catalogue_available": true
  }
}
```

Misolda faqat Namangan qatori berilgan; amaldagi `areas` katalogdagi boshqa hududlarni ham qaytaradi. Ularda ma’lumot bo‘lmasa countlar 0, `value=null` va `data_state=NO_DATA` bo‘ladi.

| Maydon | Ma’nosi |
| --- | --- |
| `data.metric` | Tanlangan ko‘rsatkich |
| `data.available` | Shu metrikani joriy so‘rov bilan hisoblashga ruxsat/moslik borligi; barcha hududlarda data borligini bildirmaydi |
| `data.reason` | Metrika o‘chirilgan bo‘lsa sababi |
| `data.unit` | `count` yoki `percent` |
| `data.parent_id` | Ochilgan hudud; milliy darajada null |
| `data.areas[]` | Bevosita hududlar jadvali va xarita qiymatlari |
| `data.total` | Shu ko‘rinishning umumiy hisoblari |
| `data.unknown` | Hududi noma’lum alohida bucket |
| `data.points` | Hozir bo‘sh; tasdiqlangan ommaviy joy agregatlari yo‘q |
| `data.catalogue_available` | Shu darajada katalog qatorlari borligi |

Har area qatorida `id/parent_id/code/name/geometry_id/source` hamda quyidagi metrikalar bor:

| Maydon | UI |
| --- | --- |
| `started_count/completed_count` | Jadvaldagi sonlar |
| `numerator/denominator` | Hisoblash asosi, tooltipda ko‘rsatish mumkin |
| `value` | **Hozir tanlangan metrika qiymati**; rang va legenda shu maydondan olinadi |
| `completion_rate` | Hududdagi umumiy yakunlash foizi yoki null |
| `data_state` | AVAILABLE, NO_DATA yoki metrika cheklovi sababi |
| `low_sample` | Backend belgisi; hozir standart konfiguratsiyada false |

Default tartib completed_count kamayish bo‘yicha; teng qiymatlar id orqali barqaror tartiblanadi.

### 10.2. Metrikalar

| metric | value formulasi | Talab |
| --- | --- | --- |
| `completed_count` | Hududda yakunlanganlar soni | Default, unit=count |
| `completion_rate` | completed / started ×100 | Barcha statuslar tanlangan bo‘lsin |
| `option_share` | Tanlangan variantni belgilaganlar / shu savolga javob berganlar ×100 | Bitta survey, choice savol va variant |

Variant ulushi:

```http
GET /api/v1/business/organizations/17/results/geography?survey_id=42&metric=option_share&metric_question_id=101&metric_option_id=501
```

Envelope yuqoridagidek. `metric=option_share`, `unit=percent` bo‘ladi. Har qatorning numerator va denominatori shu savolga tegishli.

Umumiy filtrda ham `question_id=101&option_ids[0]=501` turgan bo‘lsa:

- HTTP 200.
- `data.available=false`.
- `data.reason="REMOVE_SAME_QUESTION_FILTER"`.
- Tanlangan metric `value`lari null.
- UI “Javob ulushini ko‘rish uchun ushbu savol filtrini olib tashlang” deydi.

Bu xato HTTP status emas, qo‘llanmaydigan metrika holati. Faqat `statuses[0]=completed` bilan completion_rate so‘ralsa `ALL_STATUSES_REQUIRED` qaytadi.

**0 va ma’lumot yo‘qligi:** starts>0, completed=0 bo‘lsa qiymat 0 — haqiqiy ma’lumot. starts=0 bo‘lsa `value=null`, `data_state=NO_DATA`. Foizni nol maxraj bilan frontendda hisoblamang.

### 10.3. Viloyat va tumanga kirish

```http
GET /api/v1/business/organizations/17/results/geography?survey_id=42&parent_id=8&metric=completion_rate
```

Shakl o‘sha-o‘sha:

- `data.parent_id=8`.
- `data.areas` endi shu regionning shahar/tumanlari.
- `data.total` — regionning barcha mos urinishlari.
- `data.unknown` — regioni ma’lum, local_area_idsi noma’lum yozuvlar.
- Foiz tuman foizlarining o‘rtachasi emas; regionning o‘z sonlaridan hisoblangan.

Local area tanlanganda `parent_id=81` bilan uning `data.total` qiymatini olish mumkin; local katalog bevosita bolalarsiz bo‘lgani uchun `areas=[]` qaytadi. Leaf hududdagi `catalogue_available=false`ni “butun katalog import qilinmagan” deb talqin qilmang.

Xaritada bir regionni ochish boshqa tablarni filtrlash emas. “Hudud bo‘yicha filtrlash” bosilgandagina `region_ids` yoki `local_area_ids`ni umumiy applied filtrga yozing. “Butun O‘zbekiston” faqat map zoom/drill-downni tiklaydi; applied filtr chipini alohida olib tashlash kerak.

Milliy darajada:

`sum(areas.started_count) + unknown.started_count = total.started_count`.

Hudud ichida ham shu qoida local area va local unknown bucket bilan ishlaydi.

### 10.4. GET geometry — haqiqiy GeoJSON

Region qatlami:

```http
GET /api/v1/business/organizations/17/results/geometry?geometry_level=region
Accept: application/geo+json
Authorization: Bearer <TOKEN>
```

Local qatlami:

```http
GET /api/v1/business/organizations/17/results/geometry?geometry_level=local
```

HTTP 200, `Content-Type: application/geo+json`. **`data` wrapperi yo‘q.** `await response.json()` natijasi to‘g‘ridan-to‘g‘ri FeatureCollection.

Quyida local qatlamdagi **bitta haqiqiy feature** bilan tuzilma ko‘rsatilgan; amaldagi fayl qolgan featurelarni ham o‘z ichiga oladi:

```json
{
  "type": "FeatureCollection",
  "source": {
    "name": "OCHA COD-AB / HDX: Uzbekistan administrative boundaries",
    "url": "https://data.humdata.org/dataset/cod-ab-uzb",
    "version": "uzb_admbnda_2018b; reviewed January 2024",
    "license": "CC BY 3.0 IGO",
    "license_url": "https://creativecommons.org/licenses/by/3.0/igo/legalcode",
    "retrieved_at": "2026-11-30",
    "attribution": "OCHA; vetted by ITOS with funding from USAID; via Humanitarian Data Exchange"
  },
  "features": [
    {
      "type": "Feature",
      "id": "UZ06219",
      "properties": {
        "area_code": "UZ06219",
        "parent_code": "UZ06",
        "name": "Kogon tumani"
      },
      "geometry": {
        "type": "MultiPolygon",
        "coordinates": [
          [
            [
              [
                64.55593806249217,
                39.67235906089587
              ],
              [
                64.54966706248632,
                39.68196406090482
              ],
              [
                64.53773406247518,
                39.67952706090249
              ],
              [
                64.53468306247241,
                39.67350706089689
              ],
              [
                64.54550906248247,
                39.666610060890484
              ],
              [
                64.55593806249217,
                39.67235906089587
              ]
            ]
          ]
        ]
      }
    }
  ]
}
```

Bog‘lash tartibi:

1. `geography.data.areas[i].geometry_id` yoki katalogdagi `areas[i].code`ni oling.
2. Uni GeoJSON `feature.id` / `feature.properties.area_code` bilan solishtiring.
3. Shu featurega backenddagi `value`ni bering.
4. Nomi kerak bo‘lsa katalogdagi `name`ni ishlating; bir xil nomli city/districtni nom bo‘yicha birlashtirmang.

Bu yerda `geography` — requestdan olingan envelope o‘zgaruvchisi. Uning `data.areas` maydoni bor; GeoJSON o‘zgaruvchisida esa root `features` bor.

Xarita shakllari source snapshotdir; `source.version` va `source.attribution`ni saqlang, xaritada attribution ko‘rsating. Geometryni tez-tez qayta yuklamang: layer/source versiyasi bo‘yicha cache qiling. Data metric/filtr o‘zgarsa shape emas, faqat hisobot yangilanadi.

Hech qanday shaxsiy koordinata qaytmaydi. Geometry topilmagan area jadvalda qolsin. Geometry requesti xato bo‘lsa ham geografik jadval ishlasin. `points=[]` o‘rniga tasodifiy nuqtalar yasamang.

<a id="eksport"></a>
## 11. Eksport preview va CSV

### 11.1. GET export-preview

**Vazifa:** yuklash oynasida scope, mos urinishlar soni va fayl ustunlarini ko‘rsatish.

```http
GET /api/v1/business/organizations/17/results/export-preview?survey_id=42&export_type=responses&format=csv&search=JAV-0090&include_search=1
```

HTTP 200:

```json
{
  "data": {
    "export_type": "responses",
    "format": "csv",
    "survey_id": 42,
    "filters": {
      "survey_id": "42",
      "search": "JAV-0090",
      "export_type": "responses",
      "format": "csv",
      "include_search": "1"
    },
    "search_applied": true,
    "matched_count": 1,
    "available": true,
    "reason": null,
    "columns": [
      "Response ID",
      "Survey ID",
      "Survey",
      "Status",
      "Locale",
      "Started At",
      "Completed At",
      "Duration (seconds)",
      "Region",
      "Local area",
      "Device",
      "Channel",
      "Q101: Xizmatdan foydalanganmisiz?",
      "Q102: Qaysi xizmatlardan foydalandingiz?",
      "Q103: Xizmatni baholang",
      "Q104: Taklifingiz",
      "Q105: Qo‘shimcha izoh"
    ]
  }
}
```

- `matched_count` — mos urinishlar soni, hozirgi sahifadagi qatorlar soni emas.
- `export_type=questions`da ham bu urinishlar soni; yakuniy agregat CSV satrlari soni emas.
- `columns` — faylga kiradigan ustunlar. Jadvalda ustunni yashirish bu ro‘yxatni o‘zgartirmaydi.
- `filters` qayta ko‘rsatiladigan scope; querydan kelgan ID/boolean qiymatlar string sifatida aks etishi mumkin.
- Preview datasetni muzlatmaydi. Download paytida hisob/ruxsat qayta tekshiriladi.
- Dialog ochilganda applied filtrlarning alohida nusxasini saqlang va preview/downloadga shu parametrlarni yuboring.
- `include_search=1` va responses turi bo‘lsa ID qidiruvi qo‘llanadi. Search bo‘sh bo‘lsa alohida ID cheklovi yo‘q.
- Previewdagi `filters`ni ko‘r-ko‘rona qayta POST/GETga uzatmang; o‘zingizdagi canonical request obyektidan foydalaning. Eski aliaslar bilan normalizatsiyalangan echo bir paytning o‘zida eski va yangi maydonni o‘z ichiga olishi mumkin.

Nol natija: HTTP 200, `data.available=false`, `data.reason="NO_MATCHING_RESPONSES"`, `data.matched_count=0`. Yuklash tugmasi o‘chiriladi.

### 11.2. GET export — filtrlangan javoblar

Preview bilan **aynan bir xil** parametrlar:

```http
GET /api/v1/business/organizations/17/results/export?survey_id=42&export_type=responses&format=csv&search=JAV-0090&include_search=1
Accept: text/csv
Authorization: Bearer <TOKEN>
```

HTTP 200 headerlari:

```http
Content-Type: text/csv; charset=UTF-8
Content-Disposition: attachment; filename="results_20261130_140000.csv"
```

Body — fayl baytlari, JSON emas. Fayl UTF-8 BOM bilan boshlanadi. Quyidagi ko‘rinish o‘qish uchun, BOM ko‘rinmaydi:

```csv
"Response ID","Survey ID",Survey,Status,Locale,"Started At","Completed At","Duration (seconds)",Region,"Local area",Device,Channel,"Q101: Xizmatdan foydalanganmisiz?","Q102: Qaysi xizmatlardan foydalandingiz?","Q103: Xizmatni baholang","Q104: Taklifingiz","Q105: Qo‘shimcha izoh"
JAV-0090,42,"Mijozlar fikri",completed,uz,2026-11-30T09:00:00+00:00,2026-11-30T09:04:26+00:00,266,"Namangan viloyati","Chust tumani",mobile,,Ha,"Yetkazib berish, Qo‘llab-quvvatlash",4,"Yetkazib berishni tezlashtiring.",
```

- Barcha mos yozuvlar kiradi; page/per_page bilan cheklanmaydi.
- Export tartibi barqaror ID tartibi; jadvaldagi sort uni o‘zgartirmaydi.
- Surveylar aralashtirilsa har savolning alohida Q{id} ustuni bor; bir xil nomli boshqa savollar qo‘shilmaydi.
- Nom/telefon/email/account user_id chiqarilmaydi.
- Label tili `locale`ga, u yo‘q bo‘lsa har survey default tiliga mos.
- Xavfli formula prefiksli matnlar backendda neytrallanadi; frontend CSVni qayta yasamasdan blob sifatida saqlasin.
- Eksport hozir sinxron: 202/job_id/polling endpointi yo‘q.
- Faqat CSV ishlaydi; XLSX tanlovini ko‘rsatmang.
- Nol mos yozuv bo‘lsa download HTTP 422 `NO_MATCHING_RESPONSES` qaytaradi.

### 11.3. Savollar bo‘yicha agregat CSV

Preview:

```http
GET /api/v1/business/organizations/17/results/export-preview?survey_id=42&export_type=questions&format=csv
```

Download:

```http
GET /api/v1/business/organizations/17/results/export?survey_id=42&export_type=questions&format=csv
```

Talablar: bitta survey, `exportResults` ruxsati. Preview `data.export_type="questions"` va quyidagi `columns`ni beradi:

```json
[
  "Question ID",
  "Question",
  "Type",
  "Segment",
  "Value",
  "Count",
  "Percentage",
  "Denominator",
  "Reason"
]
```

Fayl misoli:

```csv
"Question ID",Question,Type,Segment,Value,Count,Percentage,Denominator,Reason
101,"Xizmatdan foydalanganmisiz?",single_choice,,Ha,3,75,4,
101,"Xizmatdan foydalanganmisiz?",single_choice,,Yo‘q,1,25,4,
104,Taklifingiz,short_text,,"Answer count",1,,1,
```

`segment_dimension` va `segment_values` berilsa har segment alohida belgilangan satrlar bilan chiqadi. Filtr sabab chiqarilgan segment uchun `Reason=EXCLUDED_BY_FILTER`, javob maxraji nol bo‘lsa `Reason=NO_DATA` yoziladi. Text savolda individual matn o‘rniga faqat javoblar soni eksport qilinadi.

<a id="display"></a>
## 12. POST display — respondentda savol ko‘rsatilishini qayd etish

Bu endpoint business Results ekranidan emas, **respondentning survey to‘ldirish komponentidan** chaqiriladi. Results’dagi shown/unanswered ko‘rsatkichlari shu dalilga tayanadi.

```http
POST /api/v1/respondent/participations/93/pages/11/display
Accept: application/json
Content-Type: application/json
Authorization: Bearer <RESPONDENT_TOKEN>
```

Body:

```json
{
  "question_ids": [
    101,
    102
  ]
}
```

Bu misolda 93 — hali davom etayotgan participation. Yuqoridagi detail misolidagi 90 yakunlangan, unga display yuborilsa 422 keladi.

HTTP 200:

```json
{
  "data": {
    "recorded": true
  }
}
```

Qoidalar:

- Participation faqat shu token foydalanuvchisiga tegishli bo‘lsin.
- `{page}` hozirgi sahifa bo‘lsin; survey faol, participation yakunlanmagan bo‘lsin.
- `question_ids`: bo‘sh bo‘lmagan array, ko‘pi bilan 100 ta musbat integer, takrorlanmasin.
- Faqat joriy sahifada **haqiqatan render qilingan, visible** savollarni yuboring.
- Response kelgan paytda emas, komponent ekranda ko‘rsatilgandan keyin chaqiring.
- Oldindan yuklangan `next_step` uchun hali ACK yubormang.
- Preview uchun umuman yubormang.
- Qayta yuborish ilk shown_atni o‘zgartirmaydi va dublikat hisob yaratmaydi.
- Sahifa almashsa eski ACK retrylarini bekor qiling.
- ACK yo‘q bo‘lsa backend savol ochilganini taxmin qilmaydi; display holati unknown qolishi mumkin. Mavjud haqiqiy javoblar statistikadan yo‘qolmaydi.
- `recorded=true` javob yuborildi/yakunlandi degani emas; faqat display qaydi qabul qilindi.

Egalik yo‘q — 403. Hozirgi page/visible savolga mos emas — 422 INVALID_PAGE_FLOW. Yakunlangan participation — 422 PARTICIPATION_ALREADY_COMPLETED. Faol bo‘lmagan survey — 422 SURVEY_NOT_ACTIVE.

<a id="xatolar"></a>
## 13. Xatolar, empty va unavailable

### 13.1. Yagona error envelope

HTTP 422 misoli:

```json
{
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "The given data was invalid.",
    "fields": {
      "survey_id": [
        "Survey does not belong to this organization."
      ]
    }
  }
}
```

HTTP 403 misoli:

```json
{
  "error": {
    "code": "FORBIDDEN",
    "message": "This action is unauthorized.",
    "fields": {}
  }
}
```

`message` matni til/validatorga qarab o‘zgarishi mumkin. Frontend mantiqi `HTTP status` va `error.code`ga tayanadi; maydon xatolari `error.fields`dan olinadi.

| HTTP | code | Nima qilish |
| --- | --- | --- |
| 401 | UNAUTHORIZED | Token yo‘q/eskirgan; mavjud login oqimiga qaytarish |
| 401 | INVALID_CREDENTIALS | Faqat login: email/parolni tekshirish |
| 403 | FORBIDDEN | Amalga ruxsat yo‘q; tegishli control/tabni yashirish, scope’ni tekshirish |
| 403 | ACCOUNT_INACTIVE | Faqat login: hisob faol emas |
| 404 | NOT_FOUND | Resurs yo‘q yoki shu organization/surveyga tegishli emas |
| 422 | VALIDATION_ERROR | Field xatolarini ko‘rsatish; noto‘g‘ri filtrni tuzatish |
| 422 | SURVEY_REQUIRED | Savol/text tahlili uchun bitta survey tanlash |
| 422 | INVALID_QUESTION | Text endpointiga shu surveydagi text savol kerak |
| 422 | NO_MATCHING_RESPONSES | Eksport uchun mos yozuv yo‘q |
| 422 | INVALID_PAGE_FLOW | Display ACK eskirgan page yoki visible bo‘lmagan savolga yuborilgan |
| 422 | PARTICIPATION_ALREADY_COMPLETED | Yakunlangan urinish uchun display yubormaslik |
| 422 | SURVEY_NOT_ACTIVE | Respondent survey hozir javob qabul qilmayapti |
| 429 | TOO_MANY_REQUESTS | Retry-After headeriga amal qilish; requestlarni debounce/cache qilish |
| 500 | EXPORT_FAILED | Fayl tayyorlanmadi, qayta urinish |
| 500 | INTERNAL_ERROR | Tegishli bo‘limda xato va retry ko‘rsatish |

`export_type=questions` uchun survey_id yo‘q bo‘lsa FormRequest `VALIDATION_ERROR` va `fields.survey_id` beradi. Savol tahlilida survey tanlanmagan holat `SURVEY_REQUIRED` bo‘lishi mumkin. Xato kodlarini bir xil deb taxmin qilmang.

### 13.2. HTTP xato bo‘lmagan holatlar

| Holat | Response | UI |
| --- | --- | --- |
| Surveyda javob yo‘q | 200, started_count=0, rate=null | “Bu so‘rovnomaga hali javob kelmagan” |
| Filtrga mos javob yo‘q | 200, ro‘yxat data=[], meta.total=0 | “Tanlangan filtrlarga mos javob topilmadi”, filtrni tozalash |
| Bitta status tanlangan | 200, rate=null + ALL_STATUSES_REQUIRED | Foizni — qilish va sabab ko‘rsatish |
| Segmentda denominator=0 | 200, foiz null, differences=[] | “Ma’lumot yo‘q” |
| Metrika mos emas | 200, available=false, reason | Metrika controlida sabab |
| Katalog import qilinmagan | 200, catalogue availability false | Hudud controlida ma’lumot yo‘qligi; backend sozlamasi kerak |
| Target/kvota/drop-off yo‘q | 200, available=false | Blokni yashirish yoki unavailable matni |
| Geometry yuklanmadi | Network/HTTP xato | Xatoni map ichida ko‘rsatish, jadvalni saqlash |

Hali yuklanmagan qiymatni 0 deb ko‘rsatmang. HTTP error bo‘lmagan empty/unavailable holatni umumiy sahifa xatosiga aylantirmang.

<a id="client"></a>
## 14. Tayyor fetch yordamchilari

Quyidagi JavaScript frameworkga bog‘liq emas; React/Vue/Next/Nuxt ichidagi mavjud API qatlamiga moslashtirish mumkin. Yangi frontend framework tanlash talab qilinmaydi.

```javascript
function makeResultsClient(apiOrigin, token, organizationId) {
  const origin = apiOrigin.replace(/\/+$/, "");
  const root = origin + "/api/v1/business/organizations/"
    + encodeURIComponent(organizationId) + "/results";

  function urlFor(path, params = {}) {
    const url = new URL(root + "/" + path);
    for (const [key, value] of Object.entries(params)) {
      if (value === undefined || value === null || value === "") continue;
      if (Array.isArray(value)) {
        value.forEach((item, index) => {
          url.searchParams.append(key + "[" + index + "]", String(item));
        });
      } else {
        url.searchParams.set(key,
          typeof value === "boolean" ? (value ? "1" : "0") : String(value));
      }
    }
    return url;
  }

  async function fail(response) {
    const payload = await response.json().catch(() => null);
    const error = new Error(payload?.error?.message || "Server javobi o‘qilmadi");
    error.status = response.status;
    error.code = payload?.error?.code || "HTTP_ERROR";
    error.fields = payload?.error?.fields || {};
    error.retryAfter = response.headers.get("Retry-After");
    throw error;
  }

  async function get(path, params = {}, signal) {
    const response = await fetch(urlFor(path, params), {
      method: "GET",
      headers: {
        Accept: "application/json",
        Authorization: "Bearer " + token
      },
      signal
    });
    if (!response.ok) return fail(response);
    const body = await response.json();
    if (!Object.prototype.hasOwnProperty.call(body, "data")) {
      throw new Error("Kutilgan Results data envelope kelmadi");
    }
    return body; // Obyekt ham, ro‘yxat ham body.data orqali o‘qiladi.
  }

  async function geometry(level = "region", signal) {
    const response = await fetch(urlFor("geometry", { geometry_level: level }), {
      headers: {
        Accept: "application/geo+json",
        Authorization: "Bearer " + token
      },
      signal
    });
    if (!response.ok) return fail(response);
    return response.json(); // FeatureCollection; data wrapper yo‘q.
  }

  async function download(params, signal) {
    const response = await fetch(urlFor("export", params), {
      headers: { Accept: "text/csv", Authorization: "Bearer " + token },
      signal
    });
    if (!response.ok) return fail(response);
    if (!(response.headers.get("Content-Type") || "").includes("text/csv")) {
      throw new Error("CSV fayl o‘rniga boshqa format keldi");
    }
    const disposition = response.headers.get("Content-Disposition") || "";
    const filename = /filename="([^"]+)"/i.exec(disposition)?.[1]
      || "results.csv";
    return { blob: await response.blob(), filename };
  }

  return { get, geometry, download };
}

function saveCsv(file) {
  const objectUrl = URL.createObjectURL(file.blob);
  const anchor = document.createElement("a");
  anchor.href = objectUrl;
  anchor.download = file.filename;
  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();
  setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
}
```

`HTTP_ERROR` yuqoridagi yordamchining fallback kodi; backend domen kodi sifatida qabul qilmang. Network/AbortError fetchdan alohida keladi. CSV xato javobida yordamchi JSON errorni o‘qiydi; CSV uchun `response.json()` ishlatilmaydi.

Ishlatish:

```javascript
const client = makeResultsClient(API_ORIGIN, token, organizationId);
const applied = { survey_id: selectedSurveyId, languages: ["uz", "ru"] };

const catalogue = await client.get("catalogue", { survey_id: selectedSurveyId });
const capabilities = catalogue.data.capabilities;

const overview = await client.get("summary", applied);
renderKpis(overview.data);

let selectedRow;
if (capabilities.viewResponses) {
  const page = await client.get("responses", {
    ...applied, page: 1, per_page: 25, sort: "started_at", direction: "desc"
  });
  renderRows(page.data);
  renderPagination(page.meta, page.links);
  selectedRow = page.data[0];
}

if (selectedRow && capabilities.viewResponses) {
  const detail = await client.get("responses/" + selectedRow.id, applied);
  renderDetail(detail.data); // detail.participation emas.
}

const exportParams = {
  ...structuredClone(applied),
  export_type: "responses",
  format: "csv",
  include_search: true,
  search: responseSearch
};
if (capabilities.exportResponses) {
  const preview = await client.get("export-preview", exportParams);
  if (preview.data.available) {
  // Shu yerda mavjud UI orqali scope/columns/count ko‘rsatiladi.
    const file = await client.download(exportParams);
    saveCsv(file);
  }
}
```

`renderKpis/renderRows/renderPagination/renderDetail` — sizning UI funksiyalaringiz. Misolda birinchi qator olinadi; haqiqiy UI’da foydalanuvchi tanlagan row.id bilan detail oching. Export dialogida tasdiqlash bo‘lsa downloadni tegishli tugma handlerida chaqiring.

Display uchun alohida respondent so‘rovi:

```javascript
async function recordDisplayedQuestions({
  apiOrigin, respondentToken, participationId, currentPageId,
  visibleQuestionIds, isPreview, signal
}) {
  if (isPreview || visibleQuestionIds.length === 0) return;
  const url = apiOrigin.replace(/\/+$/, "")
    + "/api/v1/respondent/participations/" + participationId
    + "/pages/" + currentPageId + "/display";
  const response = await fetch(url, {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      Authorization: "Bearer " + respondentToken
    },
    body: JSON.stringify({ question_ids: visibleQuestionIds }),
    signal
  });
  const body = await response.json();
  if (!response.ok) {
    const error = new Error(body.error?.message || "Display qaydi qabul qilinmadi");
    error.status = response.status;
    error.code = body.error?.code;
    throw error;
  }
  return body.data;
}
```

Sana/foiz/davomiylik:

```javascript
const numberFormat = new Intl.NumberFormat("ru-RU", {
  maximumFractionDigits: 1
});

function percent(value) {
  return value === null ? "—" : numberFormat.format(value) + "%";
}

function timestamp(iso) {
  return iso === null ? "—" : new Intl.DateTimeFormat("ru-RU", {
    timeZone: "Asia/Tashkent",
    year: "numeric", month: "2-digit", day: "2-digit",
    hour: "2-digit", minute: "2-digit", hour12: false
  }).format(new Date(iso));
}

function duration(seconds) {
  if (seconds === null) return "—";
  const rounded = Math.round(seconds);
  return Math.floor(rounded / 60) + " daq " + (rounded % 60) + " sek";
}
```

Bu misolda comma foiz ko‘rinishi uchun ru-RU formatter ishlatilgan; platforma i18n talabiga moslang. `if (!value)` bilan empty aniqlamang: 0 haqiqiy qiymat. Diagrammalar uchun yaxlitlanmagan server qiymatini ishlating.

<a id="oqim"></a>
## 15. Ekranni ulash tartibi va state

### 15.1. Birinchi yuklanish

1. Mavjud auth orqali token va faol organizationni oling.
2. `catalogue`ni chaqiring; capabilities va survey selectni to‘ldiring.
3. Survey tanlansa `catalogue?survey_id=...` orqali questions/optionsni oling.
4. Umumiy applied filtrlarni bitta joyda saqlang.
5. Summary va faol tab so‘rovini shu applied filtrlar bilan yuboring.
6. Xarita kerak bo‘lsa geometryni layer bo‘yicha bir marta yuklang, geography bilan code orqali ulang.
7. Responses’da numeric row.id bilan detail oching.
8. Preview va downloadga bir xil exportParams nusxasini yuboring.

### 15.2. State’larni ajratish

| State | Qayerga tegishli |
| --- | --- |
| organizationId, surveyId, sanalar, status, hudud, til, demografiya, savol filtri | Umumiy applied filtrlar |
| Panel ichidagi hali tasdiqlanmagan tanlov | Draft filters; APIga Qo‘llashdan keyin |
| Response search, sort, direction, page, per_page | Faqat jadval |
| Text search/page | Faqat ochiq matnlar |
| Map parent_id, metric va metric_question/option | Faqat xarita ko‘rinishi |
| Segment dimension/values | Faqat savol taqqoslash |
| Eksport dialogidagi scope snapshot | Preview va download |

- Tab almashganda umumiy filtrlarni yo‘qotmang.
- Organization almashganda eski survey, filter, detail va natijalarni tozalang.
- Survey almashganda oldingi savol/variant/segment tanlovlarini tozalang; mos umumiy sana/hudud filtrlarini saqlash mumkin.
- Applied region olib tashlansa uning local tanlovlari ham tozalansin.
- Panelda Cancel/X/Esc draftni bekor qiladi; Tozalash faqat draftni tozalaydi, natijani Qo‘llash yangilaydi.
- Filter chiplari butun modul bo‘yicha applied state’ni o‘zgartiradi.
- Backendga activeTab, modalOpen yoki boshqa UI maydonlarini params ichida yubormang.

### 15.3. Kech kelgan requestlardan himoya

Har panel/request guruhi uchun `AbortController` yoki request generation counter saqlang. Organization/filtr o‘zgarsa eski guruhni bekor qiling. Oldingi scope javobi yangi scope ekrani ustidan yozilmasin.

```javascript
let requestGeneration = 0;
let pendingController;

async function loadOverview(client, filters) {
  const generation = ++requestGeneration;
  pendingController?.abort();
  const controller = new AbortController();
  pendingController = controller;

  try {
    setOverviewLoading(true);
    const body = await client.get("summary", filters, controller.signal);
    if (generation !== requestGeneration) return;
    setOverview(body.data);
  } catch (error) {
    if (error.name === "AbortError" || generation !== requestGeneration) return;
    setOverviewError(error);
  } finally {
    if (generation === requestGeneration) setOverviewLoading(false);
  }
}
```

Bu helper summary uchun namuna. Alohida jadval/text/detail so‘roviga mustaqil controller qo‘llang; bitta panel requesti boshqa panelni keraksiz bekor qilmasin. Organization almashganda barcha tegishli guruhlar bekor qilinadi.

### 15.4. Frontend qabul checklisti

- [ ] Har oddiy Results JSON response `data`dan o‘qiladi.
- [ ] Ro‘yxat total/page soni `meta`dan olinadi, data.lengthdan emas.
- [ ] Faqat bitta statusda completion_rate 100%ga aylantirilmaydi.
- [ ] Null va 0 ajratiladi; rating 0 va matn "0" ko‘rinadi.
- [ ] Savol tipi bo‘yicha mos diagramma; multiple foizlari 100%dan oshishi mumkin.
- [ ] Text ruxsatsiz foydalanuvchiga ko‘rsatilmaydi.
- [ ] Detailda raw JSON o‘rniga o‘qiladigan tanlovlar/matnlar; state matnlari ishlaydi.
- [ ] Map ID/code bilan bog‘lanadi; unknown va NO_DATA alohida.
- [ ] Map drill-down umumiy filtrni yashirincha o‘zgartirmaydi.
- [ ] Geometry xatosida hudud jadvali ishlaydi.
- [ ] Eksport barcha mos yozuvlarni oladi, search scope dialogda ko‘rsatiladi.
- [ ] CSV blob sifatida saqlanadi; 422 error JSON muvaffaqiyatli fayl deb ko‘rsatilmaydi.
- [ ] Tashkilot/survey almashganda eski request natijasi yangi ekranga yozilmaydi.
- [ ] Respondent haqiqiy visible savollar renderidan keyin ACK yuboradi; preview/prefetch yubormaydi.
- [ ] Keyboard, fokus qaytarish, kichik ekran, loading/empty/error/retry holatlari tekshiriladi.

<a id="chegaralar"></a>
## 16. Eski URLlar va mavjud chegaralar

### 16.1. Eski URLlar ishlaydi, JSON formati yangilandi

Bu jadvaldagi `S=/api/v1/business/organizations/{organization}/surveys/{survey}`.

| Eski URL | Yangi tavsiya etilgan URL |
| --- | --- |
| `S/results/summary` | `R/summary?survey_id={survey}` |
| `S/results/questions/{question}` | `R/questions/{question}?survey_id={survey}` |
| `S/participations` | `R/responses?survey_id={survey}` |
| `S/participations/{participation}` | `R/responses/{participation}?survey_id={survey}` |
| `S/results/export` | `R/export?survey_id={survey}` |

Eski yo‘llar ham bir xil yangi JSON resource formatidan foydalanadi:

- Oldingi `started_count` → `data.started_count`.
- Oldingi `participation.answers` → `data.answers`.
- Oldingi root `total/per_page/current_page` → `meta.total/meta.per_page/meta.current_page`.
- Ro‘yxat `data[]` bo‘lib qoladi, `links/meta` qo‘shiladi.
- Geographic hisobot ro‘yxati `data.areas[]`.
- Display ACK `recorded` → `data.recorded`.
- CSV va GeoJSON o‘z media formatida qoladi.

Eski query aliaslar:

- `status=completed` = `statuses[0]=completed`.
- `participation_locale=ru` = `languages[0]=ru`.
- Bir aliasni yangi ekvivalenti bilan birga yubormang; 422 qaytadi.
- Yangi frontendda array parametrlarini ishlating.

### 16.2. Mavjud va hali manbaga bog‘liq imkoniyatlar

| Qism | Hozirgi holat |
| --- | --- |
| Summary, trend, supported savol agregatlari, segmentlar | Backendda mavjud |
| Text search/pagination, responses/detail | Mavjud, permission bilan |
| Geographic katalog va haqiqiy shape fayllari | Mavjud; serverda import kerak |
| CSV response/agregat eksporti | Mavjud, sinxron |
| NPS va matrix | Savol/answer turi mavjud emas; UI’da ishlaydi deb ko‘rsatilmaydi |
| Target va kvotalar | Konfiguratsiya manbasi yo‘q; available=false |
| Drop-off | Abandonment siyosati/qaydi yo‘q; available=false |
| Real demografiya va yashash hududi | Nullable snapshot maydonlari bor; profil/manba integratsiyasi kerak |
| Qurilma | Yangi startdagi User-Agentdan mobil/desktop/tablet; noma’lum agent null |
| Kanal | Maydon bor, ishonchli tarqatish manbasi hali yo‘q; mavjud bo‘lmasa null |
| Shown tarixi | Yangi respondent UI display ACKni yuborgandan keyin ishonchli to‘ladi |
| Eski urinishlar display tarixi | Dalil yetishmasa unknown; taxminiy backfill yo‘q |
| Public place hotspot | Ma’lumot manbasi yo‘q; points=[] |
| XLSX / async export jobs | Hozir implement qilinmagan |

“Ko‘rsatilmagan” metadata o‘rniga respondentning keyingi profilidan taxminiy qiymat qo‘ymang. Yangi profil o‘zgarishi tarixiy natijani qayta tasniflamasligi kerak.

### 16.3. Backend ishga tushirish sharti

Deploy qiluvchi backend dasturchi quyidagilarni bajaradi; **frontend bu buyruqlarni API orqali chaqirmaydi**:

```bash
php artisan migrate
php artisan results:import-areas
```

Birinchisi analytics jadvallari/maydonlarini yaratadi. Ikkinchisi 14 ta region darajasidagi va 199 ta shahar/tuman yozuvidan iborat bundled katalogni import qiladi; qayta bajarsa dublikat yaratmaydi, respondent javoblariga tegmaydi. Manba snapshoti, versiya va litsenziya response’dagi `source` orqali ko‘rinadi.

### 16.4. Qo‘shimcha artifactlar

Ushbu fayl frontend ulanishi uchun asosiy qo‘llanma. Quyidagilar qo‘shimcha tekshirish yoki import uchun:

- [Qisqa texnik API kontrakti](API-RESULTS.md).
- [OpenAPI](../public/docs/openapi.yaml).
- [Postman collection](../postman/Dialog_API_Collection.postman_collection.json).
- [Local Postman environment](../postman/Dialog_Local_Environment.postman_environment.json).
- [Geographic source va license](../database/data/results/SOURCE.md).
- [Implementatsiya va ochiq bog‘liqliklar rejasi](RESULTS-IMPLEMENTATION-PLAN.md).

Postman’da `baseUrl` faqat host, `token` haqiqiy login tokeni bo‘ladi. Kerakli IDlar shu muhitning API javoblaridan olinadi. Namuna qiymatlari haqiqiy DB yozuvi borligini kafolatlamaydi.
