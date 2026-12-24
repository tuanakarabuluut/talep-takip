# Talep Takip

[Kurulum](#kurulum) · [Nasıl çalışır](#nasıl-çalışır) · [Kod haritası](#kod-haritası) · [API](docs/API.md)

Şirket içi talep ve onay sistemi. Çalışanlar izin, malzeme ve IT taleplerini tek yerden açar. Kimin, hangi sırayla, ne kadar sürede onaylayacağını şirket kendisi ekrandan belirler.

**Teknolojiler:** PHP 8.3, Laravel 13, MySQL, Blade, CSS, PHPUnit, GitHub Actions

![Üç aşamalı onayda bir talep](docs/talep.png)

## Özellikler

- **Ayarlanabilir onay akışı:** Her talep türü için adımlar, onaylayacak kişi, tutar sınırı ve karar süresi ekrandan değişir. Kod değişikliği gerekmez.
- **Bütçe takibi:** Departmanların aylık bütçesi. Yönetici onaylarken kalan tutarı görür, bütçeyi aşan talep kendiliğinden sistem yöneticisine çıkar.
- **Vekâlet:** İzne çıkan onaycı, belirli tarihler için yetkisini başkasına bırakır. Geçmişte kararın kimin adına verildiği görünür.
- **Süre takibi:** Süresi dolan onay hatırlatılır, yine karar çıkmazsa sistem yöneticisine iletilir. Hafta sonları ve resmî tatiller sayılmaz.
- **Bildirimler:** Uygulama içi ve e-posta.
- **Güvenli dosya ekleri:** Talebi göremeyen kişi dosyasını da indiremez.
- **İzin kontrolü:** Yıllık bakiye, iş günü hesabı, çakışan izin. Başlamamış izin geri çekilebilir.
- **Raporlar:** Departman, tür ve ay kırılımı, onaycıların zamanında karar oranı, CSV çıktısı.
- **REST API:** Süreli, isteğe göre salt okunur anahtarlar.
- **Toplu kullanıcı ekleme:** Excel'den yapıştır, hataları gör, onayla. Herkese şifre belirleme bağlantısı gider.
- **Denetim izi:** Her talepte kim, ne zaman, ne yaptı.

## Proje hakkında

Yönetim Bilişim Sistemleri öğrencisi olarak, şirketlerde yönetici ile personel arasındaki talep trafiğini dijitalleştirmek için hazırladım. Kod, Claude (yapay zekâ) desteğiyle geliştirildi.

## Kurulum

Gerekenler: PHP 8.3 veya üstü ve Composer. Windows'ta ikisi için en kolay yol [Laravel Herd](https://herd.laravel.com).

Proje klasöründe terminal aç:

```bash
composer install
php -r "copy('.env.example', '.env');"
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

`migrate` komutu veritabanı dosyasını oluşturmayı sorarsa onayla. Adres: http://localhost:8000

**MySQL ile kullanmak için** `talep_takip` adında boş bir veritabanı oluştur, `.env` içindeki `DB_` satırlarını doldur ve `php artisan migrate --seed` komutunu yeniden çalıştır.

### Örnek hesaplar

| Rol | E-posta |
| --- | --- |
| Çalışan | calisan@ornek.test |
| Departman yöneticisi (Üretim) | yonetici@ornek.test |
| Muhasebe, 5.000 TL üzeri onaycısı | hakan@ornek.test |
| Sistem yöneticisi | admin@ornek.test |

Hepsinin şifresi `password`. Yalnızca kendi bilgisayarında denemek içindir.

### Canlıya alırken

- Örnek verileri yükleme: `php artisan migrate --force`, ardından ilk yöneticiyi oluşturmak için `php artisan talep:kur`
- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, gerçek `MAIL_*` ayarları, `QUEUE_CONNECTION=database`
- Sürekli çalışacak: `php artisan queue:work`
- Dakikada bir çalışacak (cron): `php artisan schedule:run`

Hatırlatmaları elle denemek için: `php artisan talep:hatirlat`

## Nasıl çalışır

Örnek kurulumda 28.500 TL'lik bir malzeme talebi:

```
Açıldı → Departman yöneticisi → Muhasebe (> 5.000 TL) → Sistem yöneticisi (> 10.000 TL) → Onaylandı → Tamamlandı
```

1. Talep açılınca `approval_rules` tablosundaki uygun kurallar `request_steps` tablosuna **kopyalanır**. Kural sonradan değişse de açık taleplerin akışı bozulmaz.
2. Uygulanamayan adım atlanır (talep sahibinin kendisi, yöneticisi olmayan departman). Hiç adım kalmazsa karar sistem yöneticisine düşer.
3. Karar verilirken satır kilitlenir ve yetki yeniden denetlenir. İki kişi aynı anda onaylarsa ikincisi reddedilir.

### Tablolar

```mermaid
erDiagram
    departments ||--o{ users : ""
    users ||--o{ work_requests : "açar"
    work_requests ||--|{ request_steps : "onay adımları"
    work_requests ||--|{ request_events : "geçmiş"
    work_requests ||--o{ attachments : ""
    users ||--o{ delegations : "yetki devreder"
    departments ||--o{ budgets : "aylık"
    users ||--o{ api_tokens : ""
    users |o--o{ approval_rules : "belirli kişi"
```

## Kod haritası

| Dosya | Görevi |
| --- | --- |
| `app/Services/ApprovalService.php` | Onay motoru. Okumaya buradan başla |
| `app/Services/ApproverResolver.php` | Bu talebe şu an kim karar verebilir? Vekâlet dahil |
| `app/Services/BudgetService.php` | Aylık bütçe ve aşım hesabı |
| `app/Services/UserImporter.php` | Excel/CSV'den toplu kullanıcı |
| `routes/api.php` | API adresleri |
| `app/Policies/WorkRequestPolicy.php` | Görme, onaylama, iptal yetkileri |
| `app/Services/LeaveService.php`, `WorkClock.php` | İzin bakiyesi, iş günü ve karar süresi |
| `app/Http/Controllers/ReportController.php` | SQL raporları ve CSV |
| `database/migrations/` | Tablolar |
| `tests/Feature/` | Otomatik testler |

## Testler

```bash
php artisan test
```

GitHub'a yüklendiğinde testler her değişiklikte SQLite ve MySQL üzerinde çalışacak şekilde ayarlıdır (`.github/workflows/tests.yml`).

## Bilinen sınırlar

- Dinî bayramların tarihleri her yıl elle girilir, yarım günler desteklenmez.
- Yıllık izin bir sonraki yıla devretmez.
- Toplu ekleme `.xlsx` dosyasını doğrudan okumaz: Excel'den kopyala-yapıştır veya CSV.
