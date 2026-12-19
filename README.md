# Sigara tablosu

Üç arkadaşın (Melih, Evrim, Özgür) sigara içtiği her dakikayı 24 saat × 60 dakikalık ortak bir tabloya işlediği oyun. Amaç 00:00–23:59 arasındaki 1440 dakikanın hepsini doldurmak.

- Herkesin bir rengi var: kırmızı, yeşil, mavi. İki kişi aynı dakikadaysa kutu sarı, üçü birden içtiyse beyaz yanar.
- "Şimdi yaktım" şu anki dakikadan başlayarak seçilen süreyi (varsayılan 5 dk) işler. Saat panelinden tek tek dakika eklenir; kendi dakikanı silerken onay sorulur.

## Nasıl çalışır
Sayfa iki şekilde çalışır, kendisi seçer:

**Hostingde (PHP varsa):** `index.html` ve `api.php` aynı klasöre yüklenir. Tablo sunucuda `veri/` klasöründe saklanır (klasörü `api.php` kendisi oluşturur ve dışarıdan okunmasını engeller). Telefonlar 4 saniyede bir yeniler. Her dakika için en yeni ekleme ve silme zamanı tutulduğundan hiçbir telefon eski bir kopyayla veriyi geri alamaz veya silemez.

**GitHub Pages'te (PHP yoksa):** Değişiklikler ücretsiz [ntfy.sh](https://ntfy.sh) üzerinden gider. ntfy mesajları yaklaşık 12 saat tutar, bu yüzden tablonun kopyası her telefonda saklanır ve açılan telefona yeniden gönderilir.

**Taşıma:** Sunucudaki oda boşsa sayfa son 12 saatin girdilerini ntfy'den kendisi çeker. Aynı `#oda=...` linkiyle girmek yeterli. Daha eski veriler için "Yedek kodunu kopyala" / "Yedeği yükle" kullanılır (yükleme mevcut tabloyla birleşir, hiçbir şeyi silmez).

Oda, linkteki `#oda=...` kodudur. Linki bilen tabloya yazabilir, o yüzden linki sadece oyuncularla paylaşın.

## Hostinge yükleme
1. `index.html` ve `api.php` dosyalarını sitenin klasörüne (genelde `public_html`) yükle.
2. Siteyi eski oda linkiyle aç: `https://siteniz.com/#oda=ESKİKOD`
3. Sağdaki durum yazısı "tablo sunucuda kayıtlı" diyorsa tamamdır.

## Kullanım
1. Siteyi aç, "Yeni oda kur"a bas (ya da eski oda linkiyle gir).
2. "Arkadaşları çağır" kısmındaki linki diğer ikisine at.
3. Herkes üstten kendi ismini seçer ve başlar.
