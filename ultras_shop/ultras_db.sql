-- phpMyAdmin SQL Dump
-- version 5.2.1
-- https://www.phpmyadmin.net/
--
-- Anamakine: 127.0.0.1
-- Üretim Zamanı: 01 Haz 2026, 22:49:54
-- Sunucu sürümü: 10.4.32-MariaDB
-- PHP Sürümü: 8.2.12

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Veritabanı: `ultras_db`
--

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `bakiye_talepleri`
--

CREATE TABLE `bakiye_talepleri` (
  `no` int(11) NOT NULL,
  `uye_no` int(11) NOT NULL,
  `miktar` decimal(10,2) NOT NULL,
  `durum` enum('beklemede','onaylandi','reddedildi') DEFAULT 'beklemede',
  `tarih` datetime DEFAULT current_timestamp(),
  `islem_tarihi` datetime DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

--
-- Tablo döküm verisi `bakiye_talepleri`
--

-- (örnek kayıt yok)

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `detay`
--

CREATE TABLE `detay` (
  `no` int(11) NOT NULL,
  `siparis_no` int(11) NOT NULL,
  `urun_no` int(11) NOT NULL,
  `adet` int(11) NOT NULL DEFAULT 1,
  `fiyat` decimal(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

--
-- Tablo döküm verisi `detay`
--

-- (örnek kayıt yok)

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `fiyat_gecmisi`
--

CREATE TABLE `fiyat_gecmisi` (
  `no` int(10) UNSIGNED NOT NULL,
  `urun_no` int(10) UNSIGNED NOT NULL,
  `eski_fiyat` decimal(10,2) NOT NULL,
  `yeni_fiyat` decimal(10,2) NOT NULL,
  `degistiren_no` int(10) UNSIGNED DEFAULT NULL COMMENT 'Admin uye_no',
  `tarih` datetime NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Tablo döküm verisi `fiyat_gecmisi`
--

-- (örnek kayıt yok)

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `kuponlar`
--

CREATE TABLE `kuponlar` (
  `no` int(11) NOT NULL,
  `kod` varchar(20) NOT NULL,
  `indirim` decimal(10,2) NOT NULL,
  `limit` decimal(10,2) DEFAULT 0.00,
  `aktif` tinyint(1) DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

--
-- Tablo döküm verisi `kuponlar`
--

INSERT INTO `kuponlar` (`no`, `kod`, `indirim`, `limit`, `aktif`) VALUES
(1, 'ULTRAS50', 50.00, 400.00, 1),
(2, 'ULTRAS100', 100.00, 500.00, 1),
(3, 'DEMO1000', 1000.00, 500.00, 1),
(4, 'DEMO100', 100.00, 200.00, 0);

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `siparisler`
--

CREATE TABLE `siparisler` (
  `no` int(11) NOT NULL,
  `uye_no` int(11) NOT NULL,
  `kod` varchar(20) NOT NULL,
  `ad` varchar(50) NOT NULL,
  `soyad` varchar(50) NOT NULL,
  `adres` text NOT NULL,
  `sehir` varchar(50) NOT NULL,
  `tel` varchar(20) NOT NULL,
  `mail` varchar(100) NOT NULL,
  `toplam` decimal(10,2) NOT NULL,
  `tip` enum('bakiye','kapida') NOT NULL DEFAULT 'bakiye',
  `durum` enum('beklemede','hazir','kargo','bitti') DEFAULT 'beklemede',
  `tarih` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

--
-- Tablo döküm verisi `siparisler`
--

-- (örnek kayıt yok)

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `urunler`
--

CREATE TABLE `urunler` (
  `no` int(11) NOT NULL,
  `ad` varchar(150) NOT NULL,
  `link` varchar(150) NOT NULL,
  `kat` varchar(50) NOT NULL,
  `ozet` text DEFAULT NULL,
  `fiyat` decimal(10,2) NOT NULL,
  `stok` int(11) NOT NULL DEFAULT 0,
  `ikon` varchar(50) DEFAULT '?',
  `tarih` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

--
-- Tablo döküm verisi `urunler`
--

INSERT INTO `urunler` (`no`, `ad`, `link`, `kat`, `ozet`, `fiyat`, `stok`, `ikon`, `tarih`) VALUES
(1, 'Comet Meşale', 'comet-mesale', 'meşale', 'Comet Meşale', 400.00, 49, 'urun_6a1ddb9db1f5c.jpg', '2026-06-01 19:21:01'),
(2, 'Light Queen XP1076', 'queen-mesale', 'meşale', 'Queen maşele.', 300.00, 50, 'urun_6a1dde8232426.jpg', '2026-06-01 19:33:22'),
(3, 'Karton Meşale', 'karton-mesale', 'meşale', 'Karton meşale.', 50.00, 200, 'urun_6a1ddef4ac95f.jpg', '2026-06-01 19:35:16'),
(4, 'Comet Sis', 'comet-sis', 'sis', 'Comet sis, 10 dakika yanar.', 600.00, 60, 'urun_6a1ddf599209c.jpg', '2026-06-01 19:36:57'),
(5, 'IKAROS İşaret Fişeği', 'ikaros-isaret-fisegi', 'fişek', 'IKAROS İşaret Fişeği, paraşütlü.', 600.00, 80, 'urun_6a1de02d47ea8.jpg', '2026-06-01 19:40:29'),
(6, 'Roma kandili 105 atar', 'roma-kandili', 'roma kandili', '105 atar roma kandili, elde tutulur.', 950.00, 55, 'urun_6a1de19998eb7.jpg', '2026-06-01 19:46:33'),
(7, 'Fenerbahçe kasatura döner sticker.', 'fenerbahce-kasatura-sticker', 'sticker', '', 1.00, 999, 'urun_6a1de20b55b87.jpg', '2026-06-01 19:48:27'),
(8, 'We will kill Fenerbahçe sticker.', 'we-will-sticker', 'sticker', '', 1.00, 1000, 'urun_6a1de2434ac95.jpg', '2026-06-01 19:49:23'),
(9, 'Fenerbahçe weekend madness sticker.', 'weekend-madness- sticker', 'sticker', '', 1.00, 999, 'urun_6a1de26ecb4a2.jpg', '2026-06-01 19:50:06'),
(10, 'Kadıköy guards sticker.', 'kadikoy-guards-sticker', 'sticker', '', 1.00, 999, 'urun_6a1de2cc031cc.jpg', '2026-06-01 19:51:40'),
(11, 'Fenerbahçe smoker crew sticker.', 'smoker-crew-sticker', 'sticker', '', 1.00, 996, 'urun_6a1de3777c533.jpg', '2026-06-01 19:54:31'),
(12, 'Fener hools sticker.', 'fener-hools-sticker', 'sticker', '', 1.00, 996, 'urun_6a1de3b55b8e3.jpg', '2026-06-01 19:55:33'),
(13, 'T-shirt “Love Pyro” White', 'love-pyrp', 'tshirt', '', 350.00, 59, 'urun_6a1de40a5ebcc.jpg', '2026-06-01 19:56:58'),
(14, 'Kırmızı Comet Meşale', 'kirmizi-mesale', 'meşale', 'Kırmızı comet meşale', 600.00, 60, 'urun_6a1def3aaef51.jpg', '2026-06-01 20:44:42');

-- --------------------------------------------------------

--
-- Tablo için tablo yapısı `uyeler`
--

CREATE TABLE `uyeler` (
  `no` int(11) NOT NULL,
  `ad` varchar(50) NOT NULL,
  `mail` varchar(100) NOT NULL,
  `sifre` varchar(255) NOT NULL,
  `bakiye` decimal(10,2) DEFAULT 0.00,
  `admin` tinyint(1) DEFAULT 0,
  `tarih` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_turkish_ci;

--
-- Tablo döküm verisi `uyeler`
--

INSERT INTO `uyeler` (`no`, `ad`, `mail`, `sifre`, `bakiye`, `admin`, `tarih`) VALUES
(1, 'admin', 'admin@ultras.test', '$2y$10$JqWbaJFpqCT2GOR8QrCQgOdzVuE.eRneUiYl/gX1aiWXhESotpti.', 5000.00, 1, '2026-06-01 10:00:00'),
(2, 'demo', 'demo@ultras.test', '$2y$10$PXzUR32Q1dGDvLKjDBbQEO/B3k5AVnXQjvzDx/77rfUWOKxezf4oS', 1000.00, 0, '2026-06-01 10:05:00');

--
-- Dökümü yapılmış tablolar için indeksler
--

--
-- Tablo için indeksler `bakiye_talepleri`
--
ALTER TABLE `bakiye_talepleri`
  ADD PRIMARY KEY (`no`),
  ADD KEY `uye_no` (`uye_no`);

--
-- Tablo için indeksler `detay`
--
ALTER TABLE `detay`
  ADD PRIMARY KEY (`no`),
  ADD KEY `siparis_no` (`siparis_no`),
  ADD KEY `urun_no` (`urun_no`);

--
-- Tablo için indeksler `fiyat_gecmisi`
--
ALTER TABLE `fiyat_gecmisi`
  ADD PRIMARY KEY (`no`),
  ADD KEY `idx_urun` (`urun_no`),
  ADD KEY `idx_tarih` (`tarih`);

--
-- Tablo için indeksler `kuponlar`
--
ALTER TABLE `kuponlar`
  ADD PRIMARY KEY (`no`),
  ADD UNIQUE KEY `kod` (`kod`);

--
-- Tablo için indeksler `siparisler`
--
ALTER TABLE `siparisler`
  ADD PRIMARY KEY (`no`),
  ADD UNIQUE KEY `kod` (`kod`),
  ADD KEY `uye_no` (`uye_no`);

--
-- Tablo için indeksler `urunler`
--
ALTER TABLE `urunler`
  ADD PRIMARY KEY (`no`),
  ADD UNIQUE KEY `link` (`link`);

--
-- Tablo için indeksler `uyeler`
--
ALTER TABLE `uyeler`
  ADD PRIMARY KEY (`no`),
  ADD UNIQUE KEY `ad` (`ad`),
  ADD UNIQUE KEY `mail` (`mail`);

--
-- Dökümü yapılmış tablolar için AUTO_INCREMENT değeri
--

--
-- Tablo için AUTO_INCREMENT değeri `bakiye_talepleri`
--
ALTER TABLE `bakiye_talepleri`
  MODIFY `no` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- Tablo için AUTO_INCREMENT değeri `detay`
--
ALTER TABLE `detay`
  MODIFY `no` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- Tablo için AUTO_INCREMENT değeri `fiyat_gecmisi`
--
ALTER TABLE `fiyat_gecmisi`
  MODIFY `no` int(10) UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- Tablo için AUTO_INCREMENT değeri `kuponlar`
--
ALTER TABLE `kuponlar`
  MODIFY `no` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=5;

--
-- Tablo için AUTO_INCREMENT değeri `siparisler`
--
ALTER TABLE `siparisler`
  MODIFY `no` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=1;

--
-- Tablo için AUTO_INCREMENT değeri `urunler`
--
ALTER TABLE `urunler`
  MODIFY `no` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=15;

--
-- Tablo için AUTO_INCREMENT değeri `uyeler`
--
ALTER TABLE `uyeler`
  MODIFY `no` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=3;

--
-- Dökümü yapılmış tablolar için kısıtlamalar
--

--
-- Tablo kısıtlamaları `bakiye_talepleri`
--
ALTER TABLE `bakiye_talepleri`
  ADD CONSTRAINT `bakiye_talepleri_ibfk_1` FOREIGN KEY (`uye_no`) REFERENCES `uyeler` (`no`) ON DELETE CASCADE;

--
-- Tablo kısıtlamaları `detay`
--
ALTER TABLE `detay`
  ADD CONSTRAINT `detay_ibfk_1` FOREIGN KEY (`siparis_no`) REFERENCES `siparisler` (`no`) ON DELETE CASCADE,
  ADD CONSTRAINT `detay_ibfk_2` FOREIGN KEY (`urun_no`) REFERENCES `urunler` (`no`);

--
-- Tablo kısıtlamaları `siparisler`
--
ALTER TABLE `siparisler`
  ADD CONSTRAINT `siparisler_ibfk_1` FOREIGN KEY (`uye_no`) REFERENCES `uyeler` (`no`);
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
