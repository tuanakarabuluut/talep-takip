# API

Adres: `http://localhost:8000/api/v1`. Yanıtlar JSON'dur.

## Bağlanma

1. Uygulamada sağ üstte adına tıkla, **API anahtarları** sayfasından anahtar oluştur.
2. Anahtarı her istekte gönder:

```bash
curl -H "Authorization: Bearer ANAHTARIN" -H "Accept: application/json" http://localhost:8000/api/v1/me
```

Anahtar, sahibinin yetkileriyle çalışır. "Yalnızca okuma" anahtarı talep açamaz ve karar veremez. Dakikada en fazla 60 istek yapılabilir.

## Adresler

| Yöntem | Adres | Ne yapar |
| --- | --- | --- |
| GET | `/me` | Anahtarın sahibi |
| GET | `/requests` | Görebildiğin talepler. Süzgeçler: `status`, `type`, `awaiting_me=1`, `per_page`, `page` |
| GET | `/requests/{id}` | Tek talep |
| POST | `/requests` | Talep açar |
| POST | `/requests/{id}/approve` | Onaylar. `note` isteğe bağlı |
| POST | `/requests/{id}/reject` | Reddeder. `note` zorunlu |

`type`: `leave`, `material`, `it`. `status`: `pending`, `approved`, `completed`, `rejected`, `cancelled`.

## Talep açma

```bash
curl -X POST http://localhost:8000/api/v1/requests \
  -H "Authorization: Bearer ANAHTARIN" -H "Accept: application/json" \
  -d type=material -d title="Yazıcı toneri" -d quantity=3 -d amount=4200
```

İzin için `start_date` ve `end_date` (`2027-02-01` biçiminde) gerekir.

## Hata kodları

| Kod | Anlamı |
| --- | --- |
| 401 | Anahtar yok, yanlış, süresi dolmuş veya hesap kapalı |
| 403 | Bu işlem için yetkin yok |
| 404 | Talep bulunamadı |
| 422 | Eksik veya hatalı alan. Ayrıntı `errors` içinde |
| 429 | Dakikalık sınır aşıldı |
