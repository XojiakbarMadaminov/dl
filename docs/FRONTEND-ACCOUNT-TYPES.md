# Dialog frontend • Akkaunt turini tanlash va kabinetga kirish

**2026-12-15.** Register formasiga majburiy tanlov qo‘shing. Bitta email bilan bitta akkaunt ochiladi. Akkaunt turini login orqali o‘zgartirib bo‘lmaydi.

| Formadagi tanlov | `account_type` | Himoyalangan API |
| --- | --- | --- |
| Researcher / Business | `business` | `/api/v1/business/*` |
| Participant | `participant` | `/api/v1/respondent/*` |

`researcher` tashkilot ichidagi rol. `respondent` API yo‘lida ishlatiladi. Register bu qiymatlarni qabul qilmaydi.

## 1. Ro‘yxatdan o‘tish

`POST /api/v1/auth/register` so‘rovini JSON shaklida yuboring. Participant uchun misol quyida. Business uchun `account_type` qiymatini `business` qilib yuboring.

```json
{
  "name": "Ali Karimov",
  "email": "ali@example.com",
  "password": "SecurePass123!",
  "account_type": "participant",
  "locale": "uz"
}
```

`name`, `email`, `password` va `account_type` majburiy. Parol kamida 8 belgidan iborat bo‘lsin. `password_confirmation` yuborilsa, parolga mos bo‘lishi kerak. `locale` ixtiyoriy. Register vaqtida tashkilot nomi, INN va `platform_role` yubormang.

## 2. Login va profil

`POST /api/v1/auth/login` so‘rovi o‘zgarmadi. Login formasida akkaunt turini qayta so‘ramang.

```json
{"email": "ali@example.com", "password": "SecurePass123!"}
```

Register (201) va login (200) javoblari bir xil tuzilishga ega. Akkaunt turi `user.account_type`da keladi.

```json
{
  "user": {
    "id": 8,
    "name": "Ali Karimov",
    "email": "ali@example.com",
    "locale": "uz",
    "account_type": "participant",
    "platform_role": "user",
    "status": "active",
    "created_at": "2026-12-15T10:00:00+00:00"
  },
  "token": "8|example-token"
}
```

Registerdan keyin qayta login kerak emas. Himoyalangan so‘rovlarda `Authorization: Bearer <token>` va `Accept: application/json` yuboring. Sahifa qayta ochilganda `GET /api/v1/auth/me` bilan profilni tiklang. U `user` va `organizations` qaytaradi. Register va login javoblarida `organizations` yo‘q.

Tashkilot yaratishni hali tugatmagan business foydalanuvchining `/auth/me` javobi quyidagicha bo‘ladi.

```json
{
  "user": {
    "id": 9,
    "name": "Dilshod Karimov",
    "email": "owner@example.com",
    "locale": "uz",
    "account_type": "business",
    "platform_role": "user",
    "status": "active",
    "created_at": "2026-12-15T10:00:00+00:00"
  },
  "organizations": []
}
```

## 3. Qaysi sahifani ochish kerak?

Quyidagi funksiya `/auth/me` javobini oladi. Sahifa nomlari misol uchun berilgan. Tashkilotlar ro‘yxatini faqat business akkauntning keyingi qadamini aniqlash uchun ishlating.

```js
function chooseScreen({ user, organizations }) {
  if (user.platform_role === 'admin') return 'admin';
  if (user.account_type === 'participant') return 'participant-dashboard';
  if (user.account_type === 'business' && Array.isArray(organizations)) {
    return organizations.length ? 'business-dashboard' : 'create-organization';
  }
  return 'profile-error';
}
```

- **Participant** so‘rovnoma havolasi orqali kirgan bo‘lsa, uni o‘sha so‘rovnomaga qaytaring. Tashkilot yaratish formasini ochmang.
- **Business** tashkilotsiz bo‘lsa, `POST /api/v1/business/organizations`ga `{"name":"Dialog Research","inn":"001234567"}` yuboring. INNni string shaklida saqlang. 201 dan keyin `/auth/me`ni yangilang. Tashkilot ichidagi amallar uchun tanlangan tashkilotning `current_user_role` qiymatini ishlating.
- **Admin** huquqini `user.platform_role` belgilaydi. Admin akkauntlari ham `account_type`ga ega.

## 4. Xatolar va yangilash

| HTTP va `error.code` | Frontend harakati |
| --- | --- |
| 422 `VALIDATION_ERROR` | `error.fields.account_type` xatosini tanlov yonida, `error.fields.email` xatosini email yonida ko‘rsating. |
| 403 `ACCOUNT_TYPE_MISMATCH` | Akkauntga mos kelmaydigan so‘rovni takrorlamang. Profilni yangilang va mos kabinetni oching. Tokenni saqlang. |
| 403 `FORBIDDEN` | Tashkilotga a’zolik va amal uchun ruxsatni tekshiring. |
| 401 `UNAUTHORIZED` | Eskirgan sessiyani tozalang va login sahifasini oching. |

**Yangilash tartibi.** Eski register formasi `account_type` yubormasa, yangi backend 422 qaytaradi. Frontend va backend yangilanishini muvofiqlashtiring. Eski lokal profilni `/auth/me` orqali yangilang.

Migratsiya mavjud tashkilot a’zolari va adminlarga `business`, qolganlarga `participant` turini beradi. Oldin ikkala vazifani bajargan userlar business sifatida qoladi. Eski javoblar saqlanadi, lekin business akkaunt bilan respondent sessiyasini davom ettirib bo‘lmaydi. Tashkilotsiz eski business foydalanuvchilarini va tugallanmagan sessiyalarni boshqa muhitga chiqarishdan oldin tekshiring.
