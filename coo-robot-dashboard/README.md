# AI COO Robot Dashboard BinaSifu

Versi pertama sistem ini disediakan untuk membolehkan CEO memasukkan arahan, memilih rulebook, masukkan link semasa BinaSifu, dan menjana output dalam format Word report.

## Tujuan

AI COO Robot akan:

1. Terima arahan CEO melalui dashboard.
2. Baca COO General Rulebook dahulu.
3. Baca rulebook department yang dipilih.
4. Analisa link semasa BinaSifu jika URL diberikan.
5. Buat reasoning 2 lapis:
   - Layer 1: General Reasoning
   - Layer 2: Rulebook Reasoning
6. Tentukan kategori input, tahap risiko, dan sama ada approval diperlukan.
7. Keluarkan output report dalam format Word-compatible `.doc`.
8. Simpan rekod audit dalam folder output/log jika server membenarkan.

## Fail Utama

- `index.php` — Dashboard utama untuk CEO isi arahan, rulebook, link, dan generate Word report.
- `coo-master-prompt.txt` — Prompt utama AI COO Robot.

## Status Versi Pertama

Versi pertama ini fokus kepada analisa dan Word output sahaja.

Auto-edit sistem, ubah database, ubah formula, password, quotation, legal, payment, atau claim tidak diaktifkan dalam versi pertama.

## Cara Pasang di Hostinger / WordPress Custom Folder

1. Upload folder `coo-robot-dashboard` ke server.
2. Letak dalam public directory seperti:
   - `/public_html/coo-robot-dashboard/`
3. Buka link:
   - `https://binasifu.com/coo-robot-dashboard/`
4. Masukkan API key di bahagian config dalam `index.php` jika mahu sambung ke AI API.
5. Upload atau paste rulebook.
6. Masukkan arahan CEO dan link semasa.
7. Klik Generate COO Word Report.

## Nota Keselamatan

Sistem ini tidak boleh auto-edit high risk matter.
High risk termasuk:

- Payment
- Legal document
- Quotation
- Discount
- Agreement
- Claim decision
- Delete important data
- Login / password / security
- Database structure

Untuk kes high risk, sistem hanya keluarkan Word approval report.