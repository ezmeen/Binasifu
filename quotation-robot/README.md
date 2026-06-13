# BinaSifu Quotation Robot WordPress Plugin

Folder `quotation-robot` ini ialah versi plugin WordPress untuk Quotation Robot.

## Fail Plugin

- `binasifu-quotation-robot.php` — fail utama plugin WordPress.

## Cara Pasang Dalam WordPress

1. Upload folder `quotation-robot` ke `/wp-content/plugins/quotation-robot/`.
2. Masuk WordPress Admin → **Plugins**.
3. Aktifkan plugin **BinaSifu Quotation Robot**.
4. Plugin akan cipta page WordPress dengan slug:
   - `quotation-robot`
5. Buka URL:
   - `https://binasifu.com/quotation-robot/`

## Login

- ID: `admin`
- Password: password admin yang diberi oleh owner projek.

Password tidak disimpan sebagai plain text. Plugin menyemak password menggunakan `password_verify()`, nonce WordPress, dan cookie login bertandatangan.

## Shortcode

Jika page tidak dicipta secara automatik, buat page baru di WordPress dan masukkan shortcode ini:

```text
[binasifu_quotation_robot]
```

## Semakan Kelemahan & Penambahbaikan

Kelemahan yang telah disemak dan ditambah baik:

1. **Brute-force login** — plugin kini mengunci login sementara selepas 5 cubaan gagal selama 15 minit.
2. **Cookie replay/predictability** — cookie login kini ada token rawak untuk setiap login, expiry time, dan HMAC signature.
3. **Cookie protection** — cookie kini ditetapkan dengan `HttpOnly`, `Secure` bila laman menggunakan HTTPS, dan `SameSite=Lax`.
4. **Host header redirect risk** — redirect URL kini dipaksa menggunakan host daripada `home_url()` WordPress jika request host tidak sama.
5. **Search engine indexing** — page yang mengandungi shortcode Quotation Robot kini meletakkan meta `noindex,nofollow`.

## Cadangan Production

- Tukar password sebelum live jika password pernah dikongsi dalam chat atau ticket.
- Pastikan laman menggunakan HTTPS penuh.
- Jika quotation sudah melibatkan data pelanggan atau harga sebenar, pertimbangkan untuk sambungkan akses kepada user role WordPress, audit log, dan 2FA.

## Nota

Dashboard semasa ialah tempat login-protected untuk Quotation Robot. Borang quotation, senarai harga, dan aliran approval boleh ditambah dalam plugin ini selepas struktur quotation disahkan.
