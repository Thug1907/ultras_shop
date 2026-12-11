<?php
session_start();

function resim_yukle(array $file, string $upload_dir): string {
    $izin = ['image/jpeg','image/png','image/webp','image/gif'];
    $mime = mime_content_type($file['tmp_name']);
    if (!in_array($mime, $izin))      throw new RuntimeException('Geçersiz dosya türü. Sadece JPG, PNG, WEBP, GIF.');
    if ($file['size'] > 5*1024*1024)  throw new RuntimeException('Resim boyutu maksimum 5 MB olabilir.');
    if (!is_dir($upload_dir))         mkdir($upload_dir, 0755, true);

    $src = match($mime) {
        'image/jpeg' => imagecreatefromjpeg($file['tmp_name']),
        'image/png'  => imagecreatefrompng($file['tmp_name']),
        'image/webp' => imagecreatefromwebp($file['tmp_name']),
        'image/gif'  => imagecreatefromgif($file['tmp_name']),
    };
    if (!$src) throw new RuntimeException('Resim okunamadı.');

    $w = imagesx($src);
    $h = imagesy($src);
    $side = min($w, $h);
    $sx   = (int)(($w - $side) / 2);
    $sy   = (int)(($h - $side) / 2);

    $SIZE = 600;
    $dst  = imagecreatetruecolor($SIZE, $SIZE);

    if (in_array($mime, ['image/png','image/webp'])) {
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        $trans = imagecolorallocatealpha($dst, 0, 0, 0, 127);
        imagefilledrectangle($dst, 0, 0, $SIZE-1, $SIZE-1, $trans);
        imagealphablending($dst, true);
    }

    imagecopyresampled($dst, $src, 0, 0, $sx, $sy, $SIZE, $SIZE, $side, $side);
    imagedestroy($src);

    $dosya = uniqid('urun_') . '.jpg';
    imagejpeg($dst, $upload_dir . $dosya, 88);
    imagedestroy($dst);
    return $dosya;
}

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'ultras_db');

$pdo = new PDO(
    'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',
    DB_USER, DB_PASS,
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

// --- YETKİ KONTROLÜ ---
$logged_in  = isset($_SESSION['uye_no']);
$uye_admin  = $logged_in ? (bool)$_SESSION['uye_admin'] : false;

if (!$logged_in || !$uye_admin) {
    header('Location: index.php?page=auth');
    exit;
}

$uye_ad = $_SESSION['uye_ad'];
$panel  = $_GET['panel'] ?? 'dashboard';

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

function set_flash(string $msg, string $type = 'ok'): void {
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

// --- ÜRÜN EKLE ---
if (isset($_POST['urun_ekle'])) {
    $ad    = trim($_POST['ad'] ?? '');
    $link  = trim($_POST['link'] ?? '');
    $kat   = trim($_POST['kat'] ?? '');
    $ozet  = trim($_POST['ozet'] ?? '');
    $fiyat_ham = trim($_POST['fiyat'] ?? '');
    $stok_ham  = trim($_POST['stok'] ?? '0');
    $fiyat = (float)$fiyat_ham;
    $stok  = (int)$stok_ham;
    $ikon  = 'yok.jpg';

    $hata = null;
    if ($ad === '' || $link === '' || $kat === '') {
        $hata = 'Ad, link ve kategori boş bırakılamaz.';
    } elseif (mb_strlen($ad) > 150 || mb_strlen($link) > 150 || mb_strlen($kat) > 50) {
        $hata = 'Ad ve link en fazla 150, kategori en fazla 50 karakter olabilir.';
    } elseif (!is_numeric($fiyat_ham) || $fiyat <= 0) {
        $hata = 'Fiyat sayı olmalı ve 0\'dan büyük olmalıdır.';
    } elseif (filter_var($stok_ham, FILTER_VALIDATE_INT) === false || $stok < 0) {
        $hata = 'Stok negatif olmayan bir tam sayı olmalıdır.';
    }
    if ($hata) {
        set_flash($hata, 'error');
        header('Location: ?panel=urunler'); exit;
    }

    if (!empty($_FILES['ikon']['name'])) {
        try {
            $ikon = resim_yukle($_FILES['ikon'], __DIR__ . '/uploads/urunler/');
        } catch (RuntimeException $e) {
            set_flash($e->getMessage(), 'error');
            header('Location: ?panel=urunler'); exit;
        }
    }

    try {
        $pdo->prepare('INSERT INTO urunler (ad,link,kat,ozet,fiyat,stok,ikon) VALUES (?,?,?,?,?,?,?)')
            ->execute([$ad,$link,$kat,$ozet,$fiyat,$stok,$ikon]);
        set_flash('Ürün eklendi.');
    } catch (PDOException $e) {
        if ($ikon !== 'yok.jpg' && file_exists(__DIR__ . '/uploads/urunler/' . $ikon)) {
            unlink(__DIR__ . '/uploads/urunler/' . $ikon);
        }
        if ($e->getCode() === '23000') {
            set_flash('Bu link zaten başka bir üründe kullanılıyor. Farklı bir link girin.', 'error');
        } else {
            set_flash('Ürün eklenemedi. Alanları kontrol edip tekrar deneyin.', 'error');
        }
    }
    header('Location: ?panel=urunler'); exit;
}

// --- ÜRÜN GÜNCELLE ---
if (isset($_POST['urun_guncelle'])) {
    $no    = (int)($_POST['no'] ?? 0);
    $ad    = trim($_POST['ad'] ?? '');
    $kat   = trim($_POST['kat'] ?? '');
    $ozet  = trim($_POST['ozet'] ?? '');
    $fiyat_ham = trim($_POST['fiyat'] ?? '');
    $stok_ham  = trim($_POST['stok'] ?? '0');
    $fiyat = (float)$fiyat_ham;
    $stok  = (int)$stok_ham;

    $st_r = $pdo->prepare('SELECT ikon, fiyat FROM urunler WHERE no=?');
    $st_r->execute([$no]);
    $mevcut = $st_r->fetch();
    if (!$mevcut) {
        set_flash('Ürün bulunamadı, hiçbir değişiklik yapılmadı.', 'error');
        header('Location: ?panel=urunler'); exit;
    }
    $ikon = $mevcut['ikon'] ?: 'yok.jpg';

    $hata = null;
    if ($ad === '' || $kat === '') {
        $hata = 'Ad ve kategori boş bırakılamaz.';
    } elseif (mb_strlen($ad) > 150 || mb_strlen($kat) > 50) {
        $hata = 'Ad en fazla 150, kategori en fazla 50 karakter olabilir.';
    } elseif (!is_numeric($fiyat_ham) || $fiyat <= 0) {
        $hata = 'Fiyat sayı olmalı ve 0\'dan büyük olmalıdır.';
    } elseif (filter_var($stok_ham, FILTER_VALIDATE_INT) === false || $stok < 0) {
        $hata = 'Stok negatif olmayan bir tam sayı olmalıdır.';
    }
    if ($hata) {
        set_flash($hata, 'error');
        header('Location: ?panel=urunler&edit=' . $no); exit;
    }

    if (!empty($_FILES['ikon']['name'])) {
        try {
            $upload_dir = __DIR__ . '/uploads/urunler/';
            $yeni = resim_yukle($_FILES['ikon'], $upload_dir);
            if ($ikon !== 'yok.jpg' && file_exists($upload_dir . $ikon)) {
                unlink($upload_dir . $ikon);
            }
            $ikon = $yeni;
        } catch (RuntimeException $e) {
            set_flash($e->getMessage(), 'error');
            header('Location: ?panel=urunler&edit=' . $no); exit;
        }
    }

    // Fiyat değişimini kaydet
    $eski_fiyat = (float)$mevcut['fiyat'];
    if ($eski_fiyat != $fiyat) {
        try {
            $pdo->prepare('INSERT INTO fiyat_gecmisi (urun_no, eski_fiyat, yeni_fiyat, degistiren_no) VALUES (?,?,?,?)')
                ->execute([$no, $eski_fiyat, $fiyat, $_SESSION['uye_no']]);
        } catch (Exception $ignored) {}
    }

    $pdo->prepare('UPDATE urunler SET ad=?,kat=?,ozet=?,fiyat=?,stok=?,ikon=? WHERE no=?')
        ->execute([$ad,$kat,$ozet,$fiyat,$stok,$ikon,$no]);
    set_flash('Ürün güncellendi.');
    header('Location: ?panel=urunler'); exit;
}

// --- ÜRÜN SİL ---
if (isset($_GET['urun_sil'])) {
    $no = (int)$_GET['urun_sil'];
    $st_r = $pdo->prepare('SELECT ikon FROM urunler WHERE no=?');
    $st_r->execute([$no]);
    $mevcut = $st_r->fetch();
    if (!$mevcut) {
        set_flash('Ürün bulunamadı, hiçbir kayıt silinmedi.', 'error');
        header('Location: ?panel=urunler'); exit;
    }
    try {
        $pdo->prepare('DELETE FROM urunler WHERE no=?')->execute([$no]);
        $dosya = __DIR__ . '/uploads/urunler/' . $mevcut['ikon'];
        if ($mevcut['ikon'] && $mevcut['ikon'] !== 'yok.jpg' && file_exists($dosya)) {
            unlink($dosya);
        }
        set_flash('Ürün silindi.');
    } catch (Exception $e) {
        set_flash('Ürün silinemedi (aktif siparişlerde olabilir).', 'error');
    }
    header('Location: ?panel=urunler'); exit;
}

// --- SİPARİŞ DURUM GÜNCELLE ---
if (isset($_POST['siparis_durum'])) {
    $no    = (int)($_POST['siparis_no'] ?? 0);
    $durum = $_POST['durum'] ?? '';
    $allowed = ['beklemede','hazir','kargo','bitti'];
    $var = $pdo->prepare('SELECT COUNT(*) FROM siparisler WHERE no=?');
    $var->execute([$no]);
    if (!$var->fetchColumn()) {
        set_flash('Sipariş bulunamadı, durum değiştirilmedi.', 'error');
    } elseif (!in_array($durum, $allowed, true)) {
        set_flash('Geçersiz sipariş durumu seçildi.', 'error');
    } else {
        $pdo->prepare('UPDATE siparisler SET durum=? WHERE no=?')->execute([$durum,$no]);
        set_flash('Sipariş durumu güncellendi.');
    }
    header('Location: ?panel=siparisler'); exit;
}

// --- KUPON EKLE ---
if (isset($_POST['kupon_ekle'])) {
    $kod     = strtoupper(trim($_POST['kod'] ?? ''));
    $indirim_ham = trim($_POST['indirim'] ?? '');
    $limit_ham   = trim($_POST['limit'] ?? '0');
    $indirim = (float)$indirim_ham;
    $limit   = (float)$limit_ham;
    if ($kod === '' || !preg_match('/^[A-Z0-9_-]{1,20}$/', $kod)) {
        set_flash('Kupon kodu 1-20 karakter olmalı ve yalnızca harf, rakam, - veya _ içermeli.', 'error');
    } elseif (!is_numeric($indirim_ham) || $indirim <= 0) {
        set_flash('İndirim tutarı sayı olmalı ve 0\'dan büyük olmalıdır.', 'error');
    } elseif ($limit_ham !== '' && (!is_numeric($limit_ham) || $limit < 0)) {
        set_flash('Limit negatif olmayan bir sayı olmalıdır.', 'error');
    } else {
        try {
            $pdo->prepare('INSERT INTO kuponlar (kod,indirim,`limit`,aktif) VALUES (?,?,?,1)')
                ->execute([$kod,$indirim,$limit]);
            set_flash('Kupon eklendi.');
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                set_flash('Bu kupon kodu zaten mevcut.', 'error');
            } else {
                set_flash('Kupon eklenemedi. Alanları kontrol edip tekrar deneyin.', 'error');
            }
        }
    }
    header('Location: ?panel=kuponlar'); exit;
}

// --- KUPON SİL ---
if (isset($_GET['kupon_sil'])) {
    $st = $pdo->prepare('DELETE FROM kuponlar WHERE no=?');
    $st->execute([(int)$_GET['kupon_sil']]);
    if ($st->rowCount()) {
        set_flash('Kupon silindi.');
    } else {
        set_flash('Kupon bulunamadı, hiçbir kayıt silinmedi.', 'error');
    }
    header('Location: ?panel=kuponlar'); exit;
}

// --- KUPON AKTİF/PASİF ---
if (isset($_GET['kupon_toggle'])) {
    $no = (int)$_GET['kupon_toggle'];
    $st = $pdo->prepare('UPDATE kuponlar SET aktif = 1 - aktif WHERE no=?');
    $st->execute([$no]);
    if ($st->rowCount()) {
        set_flash('Kupon durumu değiştirildi.');
    } else {
        set_flash('Kupon bulunamadı.', 'error');
    }
    header('Location: ?panel=kuponlar'); exit;
}

// --- ÜYE ADMIN YAP / KALDIR ---
if (isset($_GET['uye_admin_toggle'])) {
    $no = (int)$_GET['uye_admin_toggle'];
    if ($no === (int)$_SESSION['uye_no']) {
        set_flash('Kendi admin yetkinizi kaldıramazsınız.', 'error');
    } else {
        $st = $pdo->prepare('UPDATE uyeler SET admin = 1 - admin WHERE no=?');
        $st->execute([$no]);
        if ($st->rowCount()) {
            set_flash('Üye yetkisi değiştirildi.');
        } else {
            set_flash('Üye bulunamadı.', 'error');
        }
    }
    header('Location: ?panel=uyeler'); exit;
}

// --- ÜYE BAKİYE EKLE ---
if (isset($_POST['uye_bakiye'])) {
    $no     = (int)($_POST['uye_no'] ?? 0);
    $miktar_ham = trim($_POST['miktar'] ?? '');
    $miktar = (float)$miktar_ham;
    $st = $pdo->prepare('SELECT bakiye FROM uyeler WHERE no=?');
    $st->execute([$no]);
    $mevcut_bakiye = $st->fetchColumn();
    if ($mevcut_bakiye === false) {
        set_flash('Üye bulunamadı, bakiye değiştirilmedi.', 'error');
    } elseif (!is_numeric($miktar_ham) || $miktar == 0) {
        set_flash('Miktar sıfırdan farklı bir sayı olmalıdır.', 'error');
    } elseif ((float)$mevcut_bakiye + $miktar < 0) {
        set_flash('Bakiye sıfırın altına düşemez. Mevcut bakiye: ₺' . number_format((float)$mevcut_bakiye, 2, ',', '.'), 'error');
    } else {
        $pdo->prepare('UPDATE uyeler SET bakiye = bakiye + ? WHERE no=?')->execute([$miktar,$no]);
        set_flash('Bakiye güncellendi.');
    }
    header('Location: ?panel=uyeler'); exit;
}

// --- BAKİYE TALEBİ ONAYLA ---
if (isset($_POST['talep_onayla'])) {
    $no = (int)$_POST['talep_no'];
    try {
        $pdo->beginTransaction();
        $talep = $pdo->prepare('SELECT * FROM bakiye_talepleri WHERE no=? AND durum="beklemede"');
        $talep->execute([$no]);
        $t = $talep->fetch();
        if ($t) {
            $pdo->prepare('UPDATE uyeler SET bakiye = bakiye + ? WHERE no=?')->execute([$t['miktar'], $t['uye_no']]);
            $pdo->prepare('UPDATE bakiye_talepleri SET durum="onaylandi", islem_tarihi=NOW() WHERE no=?')->execute([$no]);
            set_flash('Bakiye talebi onaylandı ve üyeye eklendi.');
        }
        $pdo->commit();
    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash('Hata: '.$e->getMessage(), 'error');
    }
    header('Location: ?panel=uyeler'); exit;
}

// --- BAKİYE TALEBİ REDDET ---
if (isset($_POST['talep_reddet'])) {
    $no = (int)$_POST['talep_no'];
    $pdo->prepare('UPDATE bakiye_talepleri SET durum="reddedildi", islem_tarihi=NOW() WHERE no=?')->execute([$no]);
    set_flash('Bakiye talebi reddedildi.', 'error');
    header('Location: ?panel=uyeler'); exit;
}

$stats = [];
if ($panel === 'dashboard') {
    $stats['uye_sayisi']    = $pdo->query('SELECT COUNT(*) FROM uyeler')->fetchColumn();
    $stats['urun_sayisi']   = $pdo->query('SELECT COUNT(*) FROM urunler')->fetchColumn();
    $stats['siparis_sayisi']= $pdo->query('SELECT COUNT(*) FROM siparisler')->fetchColumn();
    $stats['bekleyen']      = $pdo->query("SELECT COUNT(*) FROM siparisler WHERE durum='beklemede'")->fetchColumn();
    $stats['toplam_ciro']   = $pdo->query("SELECT COALESCE(SUM(toplam),0) FROM siparisler WHERE durum='bitti'")->fetchColumn();
    $son_siparisler = $pdo->query('SELECT s.*,u.ad as uye_ad FROM siparisler s JOIN uyeler u ON s.uye_no=u.no ORDER BY s.tarih DESC LIMIT 8')->fetchAll();
}

$urunler_list = [];
$edit_urun    = null;
if ($panel === 'urunler') {
    $urunler_list = $pdo->query('SELECT * FROM urunler ORDER BY tarih DESC')->fetchAll();
    if (isset($_GET['edit'])) {
        $st = $pdo->prepare('SELECT * FROM urunler WHERE no=?');
        $st->execute([(int)$_GET['edit']]);
        $edit_urun = $st->fetch();
    }
}

$siparisler_list = [];
$siparis_detay   = null;
if ($panel === 'siparisler') {
    $durum_f = $_GET['durum'] ?? 'all';
    if ($durum_f === 'all') {
        $siparisler_list = $pdo->query('SELECT s.*,u.ad as uye_ad FROM siparisler s JOIN uyeler u ON s.uye_no=u.no ORDER BY s.tarih DESC')->fetchAll();
    } else {
        $st = $pdo->prepare('SELECT s.*,u.ad as uye_ad FROM siparisler s JOIN uyeler u ON s.uye_no=u.no WHERE s.durum=? ORDER BY s.tarih DESC');
        $st->execute([$durum_f]);
        $siparisler_list = $st->fetchAll();
    }
    if (isset($_GET['detay'])) {
        $st = $pdo->prepare('SELECT s.*,u.ad as uye_ad,u.mail as uye_mail FROM siparisler s JOIN uyeler u ON s.uye_no=u.no WHERE s.no=?');
        $st->execute([(int)$_GET['detay']]);
        $siparis_detay = $st->fetch();
        if ($siparis_detay) {
            $st2 = $pdo->prepare('SELECT d.*,ur.ad as urun_ad FROM detay d JOIN urunler ur ON d.urun_no=ur.no WHERE d.siparis_no=?');
            $st2->execute([$siparis_detay['no']]);
            $siparis_detay['kalemler'] = $st2->fetchAll();
        }
    }
}

$kuponlar_list = [];
if ($panel === 'kuponlar') {
    $kuponlar_list = $pdo->query('SELECT * FROM kuponlar ORDER BY no DESC')->fetchAll();
}

// --- RAPORLAR VERİSİ ---
$en_cok_satilan = [];
$fiyat_gecmisi  = [];
$rapor_sekme    = $_GET['rsekme'] ?? 'satis';
if ($panel === 'raporlar') {
    // En çok satılan 5 ürün (sadece tamamlanan siparişler)
    try {
        $en_cok_satilan = $pdo->query(
            "SELECT ur.no, ur.ad, ur.kat, ur.fiyat, ur.ikon,
                    COALESCE(SUM(d.adet),0) AS toplam_adet,
                    COALESCE(SUM(d.adet * ur.fiyat),0) AS toplam_ciro
             FROM urunler ur
             LEFT JOIN detay d ON d.urun_no = ur.no
             LEFT JOIN siparisler s ON s.no = d.siparis_no AND s.durum = 'bitti'
             GROUP BY ur.no, ur.ad, ur.kat, ur.fiyat, ur.ikon
             ORDER BY toplam_adet DESC
             LIMIT 5"
        )->fetchAll();
    } catch (Exception $e) { $en_cok_satilan = []; }

    // Fiyat değişim geçmişi
    try {
        $fiyat_gecmisi = $pdo->query(
            "SELECT fh.*, ur.ad as urun_ad
             FROM fiyat_gecmisi fh
             JOIN urunler ur ON ur.no = fh.urun_no
             ORDER BY fh.tarih DESC
             LIMIT 100"
        )->fetchAll();
    } catch (Exception $e) { $fiyat_gecmisi = []; }
}

$uyeler_list = [];
$bekleyen_talepler = [];
if ($panel === 'uyeler') {
    $uyeler_list = $pdo->query('SELECT * FROM uyeler ORDER BY tarih DESC')->fetchAll();
    try {
        $bekleyen_talepler = $pdo->query(
            'SELECT bt.*, u.ad as uye_ad, u.mail as uye_mail
             FROM bakiye_talepleri bt
             JOIN uyeler u ON bt.uye_no = u.no
             WHERE bt.durum = "beklemede"
             ORDER BY bt.tarih DESC'
        )->fetchAll();
    } catch (Exception $e) {
        $bekleyen_talepler = [];
    }
}

function durum_label(string $d): string {
    return match($d) {
        'beklemede' => 'Beklemede',
        'hazir'     => 'Hazırlanıyor',
        'kargo'     => 'Kargoda',
        'bitti'     => 'Teslim Edildi',
        default     => $d,
    };
}
function durum_color(string $d): string {
    return match($d) {
        'beklemede' => '#E8A020',
        'hazir'     => '#3B82F6',
        'kargo'     => '#A855F7',
        'bitti'     => '#22C55E',
        default     => '#8A8780',
    };
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>UltrasStore — Admin Panel</title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/@tabler/icons-webfont@latest/dist/tabler-icons.min.css">
<style>
@import url('https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@400;600;700;900&family=Barlow:wght@400;500;600&display=swap');
*{box-sizing:border-box;margin:0;padding:0}
:root{
  --red:#C8102E;--red-dark:#8B0A1F;--red-light:#FF1F3C;
  --gold:#FFD700;--black:#0A0A0A;--surface:#111111;
  --surface2:#1A1A1A;--surface3:#242424;
  --text:#F0EDE6;--text-muted:#8A8780;
  --border:rgba(255,255,255,0.07);--border2:rgba(255,255,255,0.13);
  --green:#22C55E;--blue:#3B82F6;--purple:#A855F7;
  --sidebar-w:240px;
}
body{background:var(--black);color:var(--text);font-family:'Barlow',sans-serif;min-height:100vh;display:flex;flex-direction:column}
a{text-decoration:none;color:inherit}
button,input[type="submit"]{cursor:pointer}

/* ── LAYOUT ── */
.admin-wrap{display:flex;flex:1;min-height:100vh}

/* ── SIDEBAR ── */
.sidebar{width:var(--sidebar-w);background:var(--surface);border-right:1px solid var(--border);display:flex;flex-direction:column;position:sticky;top:0;height:100vh;overflow-y:auto;flex-shrink:0}
.sidebar-logo{padding:1.2rem 1.2rem .8rem;border-bottom:2px solid var(--red);display:flex;align-items:center;gap:8px}
.sidebar-logo-text{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:20px;text-transform:uppercase;letter-spacing:2px}
.sidebar-logo-text span{color:var(--red)}
.sidebar-badge{background:var(--red);color:#fff;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:8px;letter-spacing:2px;padding:2px 6px;text-transform:uppercase;margin-left:2px}

.sidebar-section{padding:.5rem 0}
.sidebar-label{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:9px;letter-spacing:2px;text-transform:uppercase;color:var(--text-muted);padding:.4rem 1.2rem}
.sidebar-link{display:flex;align-items:center;gap:10px;padding:.6rem 1.2rem;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:13px;letter-spacing:.5px;text-transform:uppercase;color:var(--text-muted);transition:all .15s;position:relative}
.sidebar-link i{font-size:17px;flex-shrink:0}
.sidebar-link:hover{color:var(--text);background:var(--surface2)}
.sidebar-link.active{color:var(--text);background:var(--surface2)}
.sidebar-link.active::before{content:'';position:absolute;left:0;top:0;bottom:0;width:3px;background:var(--red)}
.sidebar-count{background:var(--red);color:#fff;font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:10px;border-radius:10px;padding:1px 7px;margin-left:auto}

.sidebar-footer{margin-top:auto;padding:1rem 1.2rem;border-top:1px solid var(--border)}
.sidebar-user{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--text-muted);margin-bottom:.5rem}
.sidebar-user strong{color:var(--text);font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:13px}
.sidebar-logout{display:flex;align-items:center;gap:6px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:11px;letter-spacing:1px;text-transform:uppercase;color:var(--red);transition:opacity .15s}
.sidebar-logout:hover{opacity:.7}

/* ── MAIN CONTENT ── */
.main{flex:1;display:flex;flex-direction:column;min-width:0}
.topbar{background:var(--surface);border-bottom:1px solid var(--border);padding:.8rem 1.5rem;display:flex;align-items:center;justify-content:space-between;gap:1rem}
.topbar-title{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:22px;text-transform:uppercase;letter-spacing:1px;display:flex;align-items:center;gap:8px}
.topbar-title i{color:var(--red)}
.topbar-back{display:flex;align-items:center;gap:6px;background:transparent;border:1px solid var(--border2);color:var(--text-muted);padding:7px 14px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:11px;letter-spacing:1.5px;text-transform:uppercase;transition:all .15s}
.topbar-back:hover{border-color:var(--text);color:var(--text)}
.content{padding:1.5rem;flex:1}

/* ── FLASH ── */
.flash{background:var(--surface2);border:1px solid var(--gold);padding:11px 18px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:13px;letter-spacing:1px;text-transform:uppercase;display:flex;align-items:center;gap:8px;margin:1rem 1.5rem 0}
.flash.error{border-color:var(--red)}
.flash.error i{color:var(--red)}
.flash i{font-size:16px;color:var(--gold)}

/* ── STAT CARDS ── */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:12px;margin-bottom:1.5rem}
.stat-card{background:var(--surface2);border:1px solid var(--border);padding:1.2rem 1.4rem;position:relative;overflow:hidden}
.stat-card::after{content:attr(data-icon);position:absolute;right:-6px;bottom:-8px;font-size:60px;opacity:.06;pointer-events:none}
.stat-label{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:10px;letter-spacing:2px;text-transform:uppercase;color:var(--text-muted);margin-bottom:.4rem}
.stat-val{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:36px;line-height:1}
.stat-val.red{color:var(--red)}
.stat-val.gold{color:var(--gold)}
.stat-val.green{color:var(--green)}
.stat-val.blue{color:var(--blue)}

/* ── TABLE ── */
.admin-table-wrap{background:var(--surface2);border:1px solid var(--border);overflow-x:auto}
.admin-table{width:100%;border-collapse:collapse;min-width:600px}
.admin-table th{background:var(--surface3);font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:10px;letter-spacing:2px;text-transform:uppercase;color:var(--text-muted);padding:.7rem 1rem;text-align:left;border-bottom:1px solid var(--border)}
.admin-table td{padding:.65rem 1rem;border-bottom:1px solid var(--border);font-size:13px;vertical-align:middle}
.admin-table tr:last-child td{border-bottom:none}
.admin-table tr:hover td{background:rgba(255,255,255,.02)}

/* ── BADGES ── */
.badge{display:inline-flex;align-items:center;gap:4px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:10px;letter-spacing:1.5px;text-transform:uppercase;padding:3px 8px;border-radius:2px}
.badge-ok{background:rgba(34,197,94,.15);color:#22C55E;border:1px solid rgba(34,197,94,.3)}
.badge-warn{background:rgba(232,160,32,.15);color:#E8A020;border:1px solid rgba(232,160,32,.3)}
.badge-info{background:rgba(59,130,246,.15);color:#3B82F6;border:1px solid rgba(59,130,246,.3)}
.badge-purple{background:rgba(168,85,247,.15);color:#A855F7;border:1px solid rgba(168,85,247,.3)}
.badge-red{background:rgba(200,16,46,.2);color:#FF5070;border:1px solid rgba(200,16,46,.3)}
.badge-muted{background:var(--surface3);color:var(--text-muted);border:1px solid var(--border)}

/* ── ACTION BUTTONS ── */
.act-btn{display:inline-flex;align-items:center;gap:4px;padding:5px 12px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:11px;letter-spacing:1px;text-transform:uppercase;border:1px solid;transition:all .15s;white-space:nowrap}
.act-btn-red{border-color:rgba(200,16,46,.4);color:#FF5070;background:rgba(200,16,46,.08)}
.act-btn-red:hover{background:var(--red);color:#fff;border-color:var(--red)}
.act-btn-gold{border-color:rgba(255,215,0,.4);color:var(--gold);background:rgba(255,215,0,.06)}
.act-btn-gold:hover{background:var(--gold);color:var(--black);border-color:var(--gold)}
.act-btn-blue{border-color:rgba(59,130,246,.4);color:#3B82F6;background:rgba(59,130,246,.06)}
.act-btn-blue:hover{background:#3B82F6;color:#fff;border-color:#3B82F6}
.act-btn-green{border-color:rgba(34,197,94,.4);color:#22C55E;background:rgba(34,197,94,.06)}
.act-btn-green:hover{background:#22C55E;color:#000;border-color:#22C55E}
.act-btn-muted{border-color:var(--border2);color:var(--text-muted);background:transparent}
.act-btn-muted:hover{border-color:var(--text);color:var(--text)}

/* ── FORM ELEMENTS ── */
.admin-form{background:var(--surface2);border:1px solid var(--border);padding:1.5rem;margin-bottom:1.5rem}
.form-title{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:16px;text-transform:uppercase;letter-spacing:1px;margin-bottom:1.2rem;padding-bottom:.7rem;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:6px}
.form-title i{color:var(--red)}
.fgrid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px;margin-bottom:12px}
.fg{display:flex;flex-direction:column;gap:5px}
.fg.full{grid-column:1/-1}
.fg label{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:10px;letter-spacing:2px;text-transform:uppercase;color:var(--text-muted)}
.fg input,.fg select,.fg textarea{background:var(--surface3);border:1px solid var(--border2);color:var(--text);padding:9px 12px;font-family:'Barlow',sans-serif;font-size:13px;outline:none;transition:border-color .15s;width:100%}
.fg input:focus,.fg select:focus,.fg textarea:focus{border-color:var(--red)}
.fg textarea{resize:vertical;min-height:70px}
.submit-btn{background:var(--red);color:#fff;border:none;padding:10px 24px;font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:13px;letter-spacing:2px;text-transform:uppercase;clip-path:polygon(6px 0%,100% 0%,calc(100% - 6px) 100%,0% 100%);transition:background .15s;display:inline-flex;align-items:center;gap:6px}
.submit-btn:hover{background:var(--red-light)}
.submit-btn.gold{background:var(--gold);color:var(--black)}
.submit-btn.gold:hover{opacity:.85}

/* ── SECTION HEADER ── */
.sec-header{display:flex;align-items:center;justify-content:space-between;margin-bottom:1rem;gap:1rem;flex-wrap:wrap}
.sec-title{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:20px;text-transform:uppercase;letter-spacing:1px}

/* ── DETAY MODAL / PANEL ── */
.detay-panel{background:var(--surface2);border:1px solid var(--border);padding:1.5rem;margin-bottom:1.5rem}
.dp-grid{display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-bottom:1rem}
.dp-field label{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:9px;letter-spacing:2px;text-transform:uppercase;color:var(--text-muted);display:block;margin-bottom:2px}
.dp-field span{font-size:14px}

/* ── FILTER CHIPS ── */
.f-chips{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:1rem}
.f-chip{background:var(--surface3);border:1px solid var(--border);color:var(--text-muted);font-family:'Barlow Condensed',sans-serif;font-weight:600;font-size:10px;letter-spacing:1.5px;text-transform:uppercase;padding:5px 12px;transition:all .15s}
.f-chip:hover,.f-chip.active{background:var(--red);color:#fff;border-color:var(--red)}

/* ── SELECT STATUS ── */
.status-select{background:var(--surface3);border:1px solid var(--border2);color:var(--text);padding:5px 8px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:11px;letter-spacing:1px;text-transform:uppercase;outline:none;cursor:pointer}
.status-select:focus{border-color:var(--gold)}

/* ── UPLOAD BOX ── */
.upload-box{position:relative;background:var(--surface3);border:2px dashed var(--border2);padding:1.25rem;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;cursor:pointer;transition:border-color .2s;min-height:110px;text-align:center}
.upload-box:hover,.upload-box.drag-over{border-color:var(--red)}
.upload-input{position:absolute;inset:0;width:100%;height:100%;opacity:0;cursor:pointer;z-index:2}
.upload-placeholder{display:flex;flex-direction:column;align-items:center;gap:5px;pointer-events:none}
.upload-placeholder span{font-family:'Barlow Condensed',sans-serif;font-weight:600;font-size:12px;letter-spacing:1px;color:var(--text-muted);text-transform:uppercase}

/* ── RESPONSIVE ── */
@media(max-width:900px){
  .sidebar{display:none}
  .dp-grid{grid-template-columns:1fr}
  .stats-grid{grid-template-columns:repeat(2,1fr)}
}
@media(max-width:500px){
  .stats-grid{grid-template-columns:1fr}
  .fgrid{grid-template-columns:1fr}
}
</style>
</head>
<body>

<div class="admin-wrap">

<aside class="sidebar">
  <div class="sidebar-logo">
    <div>
      <div class="sidebar-logo-text">ULTRAS<span>STORE</span></div>
      <span class="sidebar-badge">Admin</span>
    </div>
  </div>

  <div class="sidebar-section">
    <div class="sidebar-label">Genel</div>
    <a href="?panel=dashboard" class="sidebar-link <?= $panel==='dashboard'?'active':'' ?>">
      <i class="ti ti-dashboard"></i> Dashboard
    </a>
  </div>

  <div class="sidebar-section">
    <div class="sidebar-label">Yönetim</div>
    <a href="?panel=siparisler" class="sidebar-link <?= $panel==='siparisler'?'active':'' ?>">
      <i class="ti ti-receipt"></i> Siparişler
      <?php
        $bek = $pdo->query("SELECT COUNT(*) FROM siparisler WHERE durum='beklemede'")->fetchColumn();
        if ($bek > 0): ?>
        <span class="sidebar-count"><?= $bek ?></span>
      <?php endif; ?>
    </a>
    <a href="?panel=urunler" class="sidebar-link <?= $panel==='urunler'?'active':'' ?>">
      <i class="ti ti-package"></i> Ürünler
    </a>
    <a href="?panel=kuponlar" class="sidebar-link <?= $panel==='kuponlar'?'active':'' ?>">
      <i class="ti ti-ticket"></i> Kuponlar
    </a>
    <a href="?panel=uyeler" class="sidebar-link <?= $panel==='uyeler'?'active':'' ?>">
      <i class="ti ti-users"></i> Üyeler
    </a>
    <a href="?panel=raporlar" class="sidebar-link <?= $panel==='raporlar'?'active':'' ?>">
      <i class="ti ti-chart-bar"></i> Raporlar
    </a>
  </div>

  <div class="sidebar-footer">
    <div class="sidebar-user">
      <i class="ti ti-shield-check" style="color:var(--red)"></i>
      <div><strong><?= htmlspecialchars($uye_ad) ?></strong></div>
    </div>
    <a href="index.php?page=shop" class="sidebar-logout" style="color:var(--text-muted);margin-bottom:.4rem">
      <i class="ti ti-arrow-left"></i> Mağazaya Git
    </a><br>
    <a href="index.php?action=logout" class="sidebar-logout">
      <i class="ti ti-logout"></i> Çıkış Yap
    </a>
  </div>
</aside>

<div class="main">

  
  <div class="topbar">
    <div class="topbar-title">
      <?php $icons=['dashboard'=>'ti-dashboard','siparisler'=>'ti-receipt','urunler'=>'ti-package','kuponlar'=>'ti-ticket','uyeler'=>'ti-users','raporlar'=>'ti-chart-bar']; ?>
      <i class="ti <?= $icons[$panel] ?? 'ti-settings' ?>"></i>
      <?php echo match($panel) {
        'dashboard'  => 'Dashboard',
        'siparisler' => 'Siparişler',
        'urunler'    => 'Ürünler',
        'kuponlar'   => 'Kuponlar',
        'uyeler'     => 'Üyeler',
        'raporlar'   => 'Raporlar',
        default      => 'Panel',
      }; ?>
    </div>
    <a href="index.php?page=shop" class="topbar-back">
      <i class="ti ti-arrow-left"></i> Mağazaya Dön
    </a>
  </div>

  
  <?php if ($flash): ?>
  <div class="flash <?= $flash['type']==='error'?'error':'' ?>">
    <i class="ti ti-<?= $flash['type']==='error'?'alert-circle':'circle-check' ?>"></i>
    <?= htmlspecialchars($flash['msg']) ?>
  </div>
  <?php endif; ?>

  <div class="content">

  
  <?php if ($panel === 'dashboard'): ?>

  <div class="stats-grid">
    <div class="stat-card" data-icon="👥">
      <div class="stat-label">Toplam Üye</div>
      <div class="stat-val blue"><?= $stats['uye_sayisi'] ?></div>
    </div>
    <div class="stat-card" data-icon="📦">
      <div class="stat-label">Toplam Ürün</div>
      <div class="stat-val"><?= $stats['urun_sayisi'] ?></div>
    </div>
    <div class="stat-card" data-icon="🧾">
      <div class="stat-label">Toplam Sipariş</div>
      <div class="stat-val"><?= $stats['siparis_sayisi'] ?></div>
    </div>
    <div class="stat-card" data-icon="⏳">
      <div class="stat-label">Bekleyen Sipariş</div>
      <div class="stat-val red"><?= $stats['bekleyen'] ?></div>
    </div>
    <div class="stat-card" data-icon="💰">
      <div class="stat-label">Tamamlanan Ciro</div>
      <div class="stat-val gold">₺<?= number_format($stats['toplam_ciro'],0,',','.') ?></div>
    </div>
  </div>

  <div class="sec-header">
    <div class="sec-title">Son Siparişler</div>
    <a href="?panel=siparisler" class="act-btn act-btn-muted"><i class="ti ti-arrow-right"></i> Tümünü Gör</a>
  </div>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr>
        <th>Kod</th><th>Üye</th><th>Toplam</th><th>Yöntem</th><th>Durum</th><th>Tarih</th><th></th>
      </tr></thead>
      <tbody>
      <?php foreach ($son_siparisler as $s): ?>
        <tr>
          <td><strong style="font-family:'Barlow Condensed',sans-serif;letter-spacing:.5px">#<?= htmlspecialchars($s['kod']) ?></strong></td>
          <td><?= htmlspecialchars($s['uye_ad']) ?></td>
          <td style="color:var(--gold);font-family:'Barlow Condensed',sans-serif;font-weight:900">₺<?= number_format($s['toplam'],2,',','.') ?></td>
          <td><?= $s['tip']==='bakiye'?'<span class="badge badge-blue">Bakiye</span>':'<span class="badge badge-muted">Kapıda</span>' ?></td>
          <td><span class="badge" style="background:<?= durum_color($s['durum']) ?>22;color:<?= durum_color($s['durum']) ?>;border-color:<?= durum_color($s['durum']) ?>44"><?= durum_label($s['durum']) ?></span></td>
          <td style="color:var(--text-muted);font-size:12px"><?= date('d.m.Y H:i', strtotime($s['tarih'])) ?></td>
          <td><a href="?panel=siparisler&detay=<?= $s['no'] ?>" class="act-btn act-btn-muted"><i class="ti ti-eye"></i></a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  
  <?php elseif ($panel === 'siparisler'): ?>

  <?php if ($siparis_detay): ?>
    
    <div style="margin-bottom:1rem">
      <a href="?panel=siparisler" class="act-btn act-btn-muted"><i class="ti ti-arrow-left"></i> Listeye Dön</a>
    </div>
    <div class="detay-panel">
      <div class="form-title"><i class="ti ti-receipt"></i> Sipariş #<?= htmlspecialchars($siparis_detay['kod']) ?></div>
      <div class="dp-grid">
        <div>
          <div class="dp-field" style="margin-bottom:.75rem"><label>Üye</label><span><?= htmlspecialchars($siparis_detay['uye_ad']) ?> (<?= htmlspecialchars($siparis_detay['uye_mail']) ?>)</span></div>
          <div class="dp-field" style="margin-bottom:.75rem"><label>Ad Soyad</label><span><?= htmlspecialchars($siparis_detay['ad'].' '.$siparis_detay['soyad']) ?></span></div>
          <div class="dp-field" style="margin-bottom:.75rem"><label>Telefon</label><span><?= htmlspecialchars($siparis_detay['tel']) ?></span></div>
          <div class="dp-field" style="margin-bottom:.75rem"><label>E-Posta</label><span><?= htmlspecialchars($siparis_detay['mail']) ?></span></div>
        </div>
        <div>
          <div class="dp-field" style="margin-bottom:.75rem"><label>Adres</label><span><?= htmlspecialchars($siparis_detay['adres']) ?>, <?= htmlspecialchars($siparis_detay['sehir']) ?></span></div>
          <div class="dp-field" style="margin-bottom:.75rem"><label>Ödeme</label><span><?= $siparis_detay['tip']==='bakiye'?'Bakiye':'Kapıda' ?></span></div>
          <div class="dp-field" style="margin-bottom:.75rem"><label>Toplam</label><span style="color:var(--gold);font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:20px">₺<?= number_format($siparis_detay['toplam'],2,',','.') ?></span></div>
          <div class="dp-field"><label>Tarih</label><span><?= date('d.m.Y H:i', strtotime($siparis_detay['tarih'])) ?></span></div>
        </div>
      </div>

      <div style="font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:11px;letter-spacing:2px;text-transform:uppercase;color:var(--text-muted);margin-bottom:.5rem">Sipariş Kalemleri</div>
      <div class="admin-table-wrap" style="margin-bottom:1.25rem">
        <table class="admin-table">
          <thead><tr><th>Ürün</th><th>Adet</th><th>Birim Fiyat</th><th>Toplam</th></tr></thead>
          <tbody>
          <?php foreach ($siparis_detay['kalemler'] as $k): ?>
            <tr>
              <td><?= htmlspecialchars($k['urun_ad']) ?></td>
              <td><?= $k['adet'] ?></td>
              <td>₺<?= number_format($k['fiyat'],2,',','.') ?></td>
              <td style="color:var(--gold);font-family:'Barlow Condensed',sans-serif;font-weight:900">₺<?= number_format($k['fiyat']*$k['adet'],2,',','.') ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <form action="?panel=siparisler&detay=<?= $siparis_detay['no'] ?>" method="POST" style="display:flex;align-items:center;gap:10px;flex-wrap:wrap">
        <input type="hidden" name="siparis_no" value="<?= $siparis_detay['no'] ?>">
        <div style="font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:11px;letter-spacing:2px;text-transform:uppercase;color:var(--text-muted)">Durum:</div>
        <select name="durum" class="status-select">
          <?php foreach (['beklemede'=>'Beklemede','hazir'=>'Hazırlanıyor','kargo'=>'Kargoda','bitti'=>'Teslim Edildi'] as $v=>$l): ?>
            <option value="<?= $v ?>" <?= $siparis_detay['durum']===$v?'selected':'' ?>><?= $l ?></option>
          <?php endforeach; ?>
        </select>
        <button type="submit" name="siparis_durum" class="submit-btn"><i class="ti ti-device-floppy"></i> Kaydet</button>
      </form>
    </div>

  <?php else: ?>
    
    <div class="f-chips">
      <?php
        $durum_f = $_GET['durum'] ?? 'all';
        $fd = ['all'=>'Tümü','beklemede'=>'Beklemede','hazir'=>'Hazırlanıyor','kargo'=>'Kargoda','bitti'=>'Teslim Edildi'];
        foreach ($fd as $v=>$l):
      ?>
        <a href="?panel=siparisler&durum=<?= $v ?>" class="f-chip <?= $durum_f===$v?'active':'' ?>"><?= $l ?></a>
      <?php endforeach; ?>
    </div>

    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead><tr>
          <th>Kod</th><th>Üye</th><th>Ad Soyad</th><th>Toplam</th><th>Yöntem</th><th>Durum</th><th>Tarih</th><th></th>
        </tr></thead>
        <tbody>
        <?php foreach ($siparisler_list as $s): ?>
          <tr>
            <td><strong style="font-family:'Barlow Condensed',sans-serif">#<?= htmlspecialchars($s['kod']) ?></strong></td>
            <td><?= htmlspecialchars($s['uye_ad']) ?></td>
            <td><?= htmlspecialchars($s['ad'].' '.$s['soyad']) ?></td>
            <td style="color:var(--gold);font-family:'Barlow Condensed',sans-serif;font-weight:900">₺<?= number_format($s['toplam'],2,',','.') ?></td>
            <td><?= $s['tip']==='bakiye'?'<span class="badge badge-info">Bakiye</span>':'<span class="badge badge-muted">Kapıda</span>' ?></td>
            <td><span class="badge" style="background:<?= durum_color($s['durum']) ?>22;color:<?= durum_color($s['durum']) ?>;border-color:<?= durum_color($s['durum']) ?>44"><?= durum_label($s['durum']) ?></span></td>
            <td style="color:var(--text-muted);font-size:12px"><?= date('d.m.Y', strtotime($s['tarih'])) ?></td>
            <td><a href="?panel=siparisler&detay=<?= $s['no'] ?>" class="act-btn act-btn-blue"><i class="ti ti-eye"></i> Detay</a></td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($siparisler_list)): ?>
          <tr><td colspan="8" style="text-align:center;color:var(--text-muted);padding:2.5rem">Bu filtrede sipariş bulunamadı.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  
  <?php elseif ($panel === 'urunler'): ?>

  <?php if ($edit_urun): ?>
    
    <div style="margin-bottom:1rem">
      <a href="?panel=urunler" class="act-btn act-btn-muted"><i class="ti ti-arrow-left"></i> Listeye Dön</a>
    </div>
    <div class="admin-form">
      <div class="form-title"><i class="ti ti-pencil"></i> Ürün Düzenle — <?= htmlspecialchars($edit_urun['ad']) ?></div>
      <form action="?panel=urunler&edit=<?= $edit_urun['no'] ?>" method="POST" enctype="multipart/form-data">
        <input type="hidden" name="no" value="<?= $edit_urun['no'] ?>">
        <div class="fgrid">
          <div class="fg full"><label>Ürün Adı *</label><input type="text" name="ad" value="<?= htmlspecialchars($edit_urun['ad']) ?>" required></div>
          <div class="fg"><label>Kategori *</label>
            <select name="kat" required>
              <?php foreach (['meşale','atkı','bayrak','sticker','tshirt','maske','fişek','sis','roma kandili','pankart'] as $k): ?>
                <option value="<?= $k ?>" <?= $edit_urun['kat']===$k?'selected':'' ?>><?= ucfirst($k) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg"><label>Fiyat (₺) *</label><input type="number" step="0.01" min="0" name="fiyat" value="<?= $edit_urun['fiyat'] ?>" required></div>
          <div class="fg"><label>Stok</label><input type="number" min="0" name="stok" value="<?= $edit_urun['stok'] ?>"></div>
          <div class="fg full">
            <label>Ürün İkonu <span style="color:var(--text-muted);font-size:9px;letter-spacing:1px">(Yeni resim seçilmezse mevcut korunur — maks. 5 MB)</span></label>
            <div class="upload-box" id="uploadBoxEdit">
              <input type="file" name="ikon" id="resimEdit" accept="image/*" class="upload-input">
              <?php
                $mevcut_ikon = $edit_urun['ikon'] ?? 'yok.jpg';
                $ikon_yol = 'uploads/urunler/' . $mevcut_ikon;
                $ikon_var = ($mevcut_ikon !== 'yok.jpg' && file_exists(__DIR__ . '/' . $ikon_yol));
              ?>
              <div class="upload-placeholder" id="phEdit" style="<?= $ikon_var ? 'display:none' : '' ?>">
                <i class="ti ti-cloud-upload" style="font-size:28px;color:var(--text-muted)"></i>
                <span>Yeni resim seçmek için tıklayın veya sürükleyin</span>
                <span style="font-size:11px;color:var(--text-muted)">Mevcut: <?= htmlspecialchars($mevcut_ikon) ?></span>
              </div>
              <img id="previewEdit" src="<?= $ikon_var ? htmlspecialchars($ikon_yol) : '' ?>" alt=""
                   style="<?= $ikon_var ? '' : 'display:none;' ?>max-height:160px;max-width:100%;border-radius:2px;object-fit:contain">
              <?php if ($ikon_var): ?>
              <div id="editResimAlt" style="margin-top:6px;font-size:11px;color:var(--text-muted);font-family:'Barlow Condensed',sans-serif;letter-spacing:1px">
                Mevcut ikon — değiştirmek için yeni dosya seçin
              </div>
              <?php endif; ?>
            </div>
          </div>
          <div class="fg full"><label>Özet</label><textarea name="ozet"><?= htmlspecialchars($edit_urun['ozet'] ?? '') ?></textarea></div>
        </div>
        <button type="submit" name="urun_guncelle" class="submit-btn"><i class="ti ti-device-floppy"></i> Kaydet</button>
      </form>
    </div>

  <?php else: ?>
    
    <div class="admin-form">
      <div class="form-title"><i class="ti ti-plus"></i> Yeni Ürün Ekle</div>
      <form action="?panel=urunler" method="POST" enctype="multipart/form-data">
        <div class="fgrid">
          <div class="fg full"><label>Ürün Adı *</label><input type="text" name="ad" placeholder="Profesyonel Meşale" required></div>
          <div class="fg"><label>URL Linki *</label><input type="text" name="link" placeholder="profesyonel-mesale" required></div>
          <div class="fg"><label>Kategori *</label>
            <select name="kat" required>
              <option value="">Seçin…</option>
              <?php foreach (['meşale','atkı','bayrak','sticker','tshirt','maske','fişek','sis','roma kandili','pankart'] as $k): ?>
                <option value="<?= $k ?>"><?= ucfirst($k) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="fg"><label>Fiyat (₺) *</label><input type="number" step="0.01" min="0" name="fiyat" placeholder="99.90" required></div>
          <div class="fg"><label>Stok</label><input type="number" min="0" name="stok" placeholder="50"></div>
          <div class="fg full">
            <label>Ürün İkonu <span style="color:var(--text-muted);font-size:9px;letter-spacing:1px">(JPG/PNG/WEBP — maks. 5 MB)</span></label>
            <div class="upload-box" id="uploadBoxAdd">
              <input type="file" name="ikon" id="resimAdd" accept="image/*" class="upload-input">
              <div class="upload-placeholder" id="phAdd">
                <i class="ti ti-cloud-upload" style="font-size:28px;color:var(--text-muted)"></i>
                <span>Resim seçmek için tıklayın veya sürükleyin</span>
                <span style="font-size:11px;color:var(--text-muted)">Yüklenmezse ürün "yok.jpg" ikonu ile kaydedilir</span>
              </div>
              <img id="previewAdd" src="" alt="" style="display:none;max-height:160px;max-width:100%;border-radius:2px;object-fit:contain">
            </div>
          </div>
          <div class="fg full"><label>Özet</label><textarea name="ozet" placeholder="Ürün açıklaması…"></textarea></div>
        </div>
        <button type="submit" name="urun_ekle" class="submit-btn"><i class="ti ti-plus"></i> Ürün Ekle</button>
      </form>
    </div>

    
    <div class="sec-header">
      <div class="sec-title">Tüm Ürünler (<?= count($urunler_list) ?>)</div>
    </div>
    <div class="admin-table-wrap">
      <table class="admin-table">
        <thead><tr>
          <th>Ad</th><th>Kat</th><th>Fiyat</th><th>Stok</th><th>Tarih</th><th>İşlem</th>
        </tr></thead>
        <tbody>
        <?php foreach ($urunler_list as $u): ?>
          <tr>
            <td><strong><?= htmlspecialchars($u['ad']) ?></strong></td>
            <td><span class="badge badge-muted"><?= htmlspecialchars($u['kat']) ?></span></td>
            <td style="font-family:'Barlow Condensed',sans-serif;font-weight:900;color:var(--gold)">₺<?= number_format($u['fiyat'],2,',','.') ?></td>
            <td>
              <?php if ($u['stok'] <= 0): ?>
                <span class="badge badge-red">Tükendi</span>
              <?php elseif ($u['stok'] <= 10): ?>
                <span class="badge badge-warn"><?= $u['stok'] ?> adet</span>
              <?php else: ?>
                <span class="badge badge-ok"><?= $u['stok'] ?> adet</span>
              <?php endif; ?>
            </td>
            <td style="color:var(--text-muted);font-size:12px"><?= date('d.m.Y', strtotime($u['tarih'])) ?></td>
            <td style="display:flex;gap:6px;flex-wrap:wrap">
              <a href="?panel=urunler&edit=<?= $u['no'] ?>" class="act-btn act-btn-gold"><i class="ti ti-pencil"></i></a>
              <a href="?panel=urunler&urun_sil=<?= $u['no'] ?>" class="act-btn act-btn-red" onclick="return confirm('Ürünü silmek istediğinizden emin misiniz?')"><i class="ti ti-trash"></i></a>
            </td>
          </tr>
        <?php endforeach; ?>
        <?php if (empty($urunler_list)): ?>
          <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:2.5rem">Henüz ürün eklenmemiş.</td></tr>
        <?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

  
  <?php elseif ($panel === 'raporlar'): ?>

  <!-- Sekme Navigasyonu -->
  <div class="f-chips" style="margin-bottom:1.5rem">
    <a href="?panel=raporlar&rsekme=satis"  class="f-chip <?= $rapor_sekme==='satis' ?'active':'' ?>">
      <i class="ti ti-trending-up" style="font-size:12px"></i> En Çok Satılan 5 Ürün
    </a>
    <a href="?panel=raporlar&rsekme=fiyat" class="f-chip <?= $rapor_sekme==='fiyat'?'active':'' ?>">
      <i class="ti ti-history" style="font-size:12px"></i> Fiyat Değişim Geçmişi
    </a>
  </div>

  <?php if ($rapor_sekme === 'satis'): ?>
  <!-- ── EN ÇOK SATILAN 5 ÜRÜN ── -->
  <div class="sec-header">
    <div class="sec-title"><i class="ti ti-trophy" style="color:var(--gold);font-size:18px"></i> En Çok Satılan 5 Ürün</div>
    <span style="font-family:'Barlow Condensed',sans-serif;font-size:11px;letter-spacing:1px;color:var(--text-muted);text-transform:uppercase">Sadece tamamlanan siparişler dahil</span>
  </div>

  <?php if (empty($en_cok_satilan)): ?>
    <div style="background:var(--surface2);border:1px solid var(--border);padding:2.5rem;text-align:center;color:var(--text-muted);font-family:'Barlow Condensed',sans-serif;letter-spacing:1px;text-transform:uppercase;font-size:13px">
      <i class="ti ti-package-off" style="font-size:32px;display:block;margin-bottom:.5rem"></i>
      Henüz tamamlanan sipariş verisi yok.
    </div>
  <?php else: ?>

  <!-- Podium kartları -->
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:1.5rem">
    <?php foreach ($en_cok_satilan as $i => $u):
      $medal = ['🥇','🥈','🥉','4️⃣','5️⃣'][$i] ?? ($i+1);
      $border_col = ['var(--gold)','#C0C0C0','#CD7F32','var(--border)','var(--border)'][$i] ?? 'var(--border)';
      $ikon_src = ($u['ikon'] && $u['ikon'] !== 'yok.jpg') ? 'uploads/urunler/'.htmlspecialchars($u['ikon']) : '';
    ?>
    <div style="background:var(--surface2);border:1px solid <?= $border_col ?>;padding:1.2rem;position:relative;overflow:hidden">
      <div style="position:absolute;top:10px;right:12px;font-size:26px;opacity:.8"><?= $medal ?></div>
      <?php if ($ikon_src): ?>
        <img src="<?= $ikon_src ?>" alt="" style="width:54px;height:54px;object-fit:cover;margin-bottom:.7rem;border:1px solid var(--border)">
      <?php else: ?>
        <div style="width:54px;height:54px;background:var(--surface3);display:flex;align-items:center;justify-content:center;margin-bottom:.7rem;border:1px solid var(--border)">
          <i class="ti ti-package" style="font-size:22px;color:var(--text-muted)"></i>
        </div>
      <?php endif; ?>
      <div style="font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:15px;margin-bottom:3px"><?= htmlspecialchars($u['ad']) ?></div>
      <div style="margin-bottom:.7rem"><span class="badge badge-muted"><?= htmlspecialchars($u['kat']) ?></span></div>
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:12px;color:var(--text-muted);text-transform:uppercase;letter-spacing:1px;margin-bottom:2px">Satış Adedi</div>
      <div style="font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:28px;color:var(--red);line-height:1"><?= number_format($u['toplam_adet'],0,',','.') ?></div>
      <div style="font-family:'Barlow Condensed',sans-serif;font-size:11px;color:var(--text-muted);margin-top:.4rem">
        Ciro: <span style="color:var(--gold);font-weight:900">₺<?= number_format($u['toplam_ciro'],2,',','.') ?></span>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- Tablo özeti -->
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr>
        <th>#</th><th>Ürün</th><th>Kategori</th><th>Güncel Fiyat</th><th>Toplam Satış</th><th>Toplam Ciro</th>
      </tr></thead>
      <tbody>
      <?php foreach ($en_cok_satilan as $i => $u): ?>
        <tr>
          <td style="font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:18px;color:<?= ['var(--gold)','#C0C0C0','#CD7F32','var(--text-muted)','var(--text-muted)'][$i]?:'var(--text-muted)' ?>">
            #<?= $i+1 ?>
          </td>
          <td><strong><?= htmlspecialchars($u['ad']) ?></strong></td>
          <td><span class="badge badge-muted"><?= htmlspecialchars($u['kat']) ?></span></td>
          <td style="color:var(--gold);font-family:'Barlow Condensed',sans-serif;font-weight:900">₺<?= number_format($u['fiyat'],2,',','.') ?></td>
          <td style="font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:16px;color:var(--red)"><?= number_format($u['toplam_adet'],0,',','.') ?> adet</td>
          <td style="font-family:'Barlow Condensed',sans-serif;font-weight:900;color:var(--green)">₺<?= number_format($u['toplam_ciro'],2,',','.') ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; // empty en_cok_satilan ?>

  <?php elseif ($rapor_sekme === 'fiyat'): ?>
  <!-- ── FİYAT DEĞİŞİM GEÇMİŞİ ── -->
  <div class="sec-header">
    <div class="sec-title"><i class="ti ti-history" style="color:var(--blue);font-size:18px"></i> Fiyat Değişim Geçmişi</div>
    <span style="font-family:'Barlow Condensed',sans-serif;font-size:11px;letter-spacing:1px;color:var(--text-muted);text-transform:uppercase">Son 100 değişim</span>
  </div>

  <?php if (empty($fiyat_gecmisi)): ?>
    <div style="background:var(--surface2);border:1px solid var(--border);padding:2.5rem;text-align:center;color:var(--text-muted);font-family:'Barlow Condensed',sans-serif;letter-spacing:1px;text-transform:uppercase;font-size:13px">
      <i class="ti ti-history-off" style="font-size:32px;display:block;margin-bottom:.5rem"></i>
      Henüz fiyat değişikliği kaydedilmemiş.<br>
      <span style="font-size:10px;opacity:.6">Bir ürünün fiyatını güncellediğinizde buraya otomatik kaydedilir.</span>
    </div>
  <?php else: ?>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr>
        <th>Ürün</th><th>Eski Fiyat</th><th>Yeni Fiyat</th><th>Fark</th><th>Tarih</th>
      </tr></thead>
      <tbody>
      <?php foreach ($fiyat_gecmisi as $f):
        $fark = $f['yeni_fiyat'] - $f['eski_fiyat'];
        $artis = $fark > 0;
      ?>
        <tr>
          <td><strong><?= htmlspecialchars($f['urun_ad']) ?></strong></td>
          <td style="font-family:'Barlow Condensed',sans-serif;font-weight:700;color:var(--text-muted)">₺<?= number_format($f['eski_fiyat'],2,',','.') ?></td>
          <td style="font-family:'Barlow Condensed',sans-serif;font-weight:900;color:var(--gold)">₺<?= number_format($f['yeni_fiyat'],2,',','.') ?></td>
          <td>
            <span class="badge <?= $artis ? 'badge-red' : 'badge-ok' ?>">
              <i class="ti ti-arrow-<?= $artis ? 'up' : 'down' ?>" style="font-size:10px"></i>
              <?= $artis ? '+' : '' ?>₺<?= number_format(abs($fark),2,',','.') ?>
              (<?= $artis ? '+' : '' ?><?= number_format(($fark / max($f['eski_fiyat'],0.01)) * 100, 1) ?>%)
            </span>
          </td>
          <td style="color:var(--text-muted);font-size:12px"><?= date('d.m.Y H:i', strtotime($f['tarih'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

  <?php endif; // rapor_sekme ?>


  <?php elseif ($panel === 'kuponlar'): ?>

  <div class="admin-form">
    <div class="form-title"><i class="ti ti-plus"></i> Yeni Kupon</div>
    <form action="?panel=kuponlar" method="POST">
      <div class="fgrid">
        <div class="fg"><label>Kupon Kodu *</label><input type="text" name="kod" placeholder="ULTRAS50" required style="text-transform:uppercase"></div>
        <div class="fg"><label>İndirim Tutarı (₺) *</label><input type="number" step="0.01" min="0.01" name="indirim" placeholder="50.00" required></div>
        <div class="fg"><label>Min. Sipariş Tutarı (₺)</label><input type="number" step="0.01" min="0" name="limit" placeholder="0 = sınırsız"></div>
      </div>
      <button type="submit" name="kupon_ekle" class="submit-btn"><i class="ti ti-ticket"></i> Kupon Ekle</button>
    </form>
  </div>

  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr>
        <th>Kod</th><th>İndirim</th><th>Min. Tutar</th><th>Durum</th><th>İşlem</th>
      </tr></thead>
      <tbody>
      <?php foreach ($kuponlar_list as $k): ?>
        <tr>
          <td><strong style="font-family:'Barlow Condensed',sans-serif;font-size:15px;letter-spacing:1px"><?= htmlspecialchars($k['kod']) ?></strong></td>
          <td style="color:var(--green);font-family:'Barlow Condensed',sans-serif;font-weight:900">₺<?= number_format($k['indirim'],2,',','.') ?></td>
          <td style="color:var(--text-muted)"><?= $k['limit']>0 ? '₺'.number_format($k['limit'],2,',','.') : '—' ?></td>
          <td>
            <?php if ($k['aktif']): ?>
              <span class="badge badge-ok">Aktif</span>
            <?php else: ?>
              <span class="badge badge-red">Pasif</span>
            <?php endif; ?>
          </td>
          <td style="display:flex;gap:6px">
            <a href="?panel=kuponlar&kupon_toggle=<?= $k['no'] ?>" class="act-btn <?= $k['aktif']?'act-btn-muted':'act-btn-green' ?>">
              <i class="ti ti-<?= $k['aktif']?'toggle-right':'toggle-left' ?>"></i> <?= $k['aktif']?'Pasif Et':'Aktif Et' ?>
            </a>
            <a href="?panel=kuponlar&kupon_sil=<?= $k['no'] ?>" class="act-btn act-btn-red" onclick="return confirm('Kuponu sil?')">
              <i class="ti ti-trash"></i>
            </a>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($kuponlar_list)): ?>
        <tr><td colspan="5" style="text-align:center;color:var(--text-muted);padding:2.5rem">Henüz kupon eklenmemiş.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  
  <?php elseif ($panel === 'uyeler'): ?>

  
  <?php if (!empty($bekleyen_talepler)): ?>
  <div class="sec-header" style="margin-bottom:0">
    <div class="sec-title" style="color:var(--gold)">
      <i class="ti ti-clock-dollar" style="font-size:16px"></i>
      Bekleyen Bakiye Talepleri
      <span class="sidebar-count" style="margin-left:6px"><?= count($bekleyen_talepler) ?></span>
    </div>
  </div>
  <div class="admin-table-wrap" style="margin-bottom:1.5rem;border-color:rgba(255,215,0,.25)">
    <table class="admin-table">
      <thead><tr>
        <th>#</th><th>Üye</th><th>E-Posta</th><th>Talep Edilen Miktar</th><th>Tarih</th><th>İşlem</th>
      </tr></thead>
      <tbody>
      <?php foreach ($bekleyen_talepler as $t): ?>
        <tr>
          <td style="color:var(--text-muted);font-size:12px"><?= $t['no'] ?></td>
          <td><strong><?= htmlspecialchars($t['uye_ad']) ?></strong></td>
          <td style="font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($t['uye_mail']) ?></td>
          <td style="color:var(--gold);font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:16px">
            ₺<?= number_format($t['miktar'],2,',','.') ?>
          </td>
          <td style="color:var(--text-muted);font-size:12px"><?= date('d.m.Y H:i', strtotime($t['tarih'])) ?></td>
          <td>
            <div style="display:flex;gap:6px;align-items:center">
              <form action="?panel=uyeler" method="POST" style="display:inline">
                <input type="hidden" name="talep_no" value="<?= $t['no'] ?>">
                <button type="submit" name="talep_onayla" class="act-btn act-btn-green"
                  onclick="return confirm('₺<?= number_format($t['miktar'],2,',','.') ?> tutarındaki talebi onaylayıp üyeye eklensin mi?')">
                  <i class="ti ti-check"></i> Onayla
                </button>
              </form>
              <form action="?panel=uyeler" method="POST" style="display:inline">
                <input type="hidden" name="talep_no" value="<?= $t['no'] ?>">
                <button type="submit" name="talep_reddet" class="act-btn act-btn-red"
                  onclick="return confirm('Talebi reddetmek istediğinizden emin misiniz?')">
                  <i class="ti ti-x"></i> Reddet
                </button>
              </form>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php else: ?>
  <div style="background:var(--surface2);border:1px solid var(--border);padding:12px 18px;margin-bottom:1.5rem;display:flex;align-items:center;gap:8px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:12px;letter-spacing:1px;text-transform:uppercase;color:var(--text-muted)">
    <i class="ti ti-check" style="color:var(--green)"></i> Bekleyen bakiye talebi yok
  </div>
  <?php endif; ?>

  
  <div class="sec-header" style="margin-bottom:0">
    <div class="sec-title">Tüm Üyeler (<?= count($uyeler_list) ?>)</div>
  </div>
  <div class="admin-table-wrap">
    <table class="admin-table">
      <thead><tr>
        <th>#</th><th>Kullanıcı Adı</th><th>E-Posta</th><th>Bakiye</th><th>Rol</th><th>Kayıt</th><th>İşlem</th>
      </tr></thead>
      <tbody>
      <?php foreach ($uyeler_list as $u): ?>
        <tr>
          <td style="color:var(--text-muted);font-size:12px"><?= $u['no'] ?></td>
          <td><strong><?= htmlspecialchars($u['ad']) ?></strong></td>
          <td style="font-size:12px;color:var(--text-muted)"><?= htmlspecialchars($u['mail']) ?></td>
          <td style="color:var(--gold);font-family:'Barlow Condensed',sans-serif;font-weight:900">₺<?= number_format($u['bakiye'],2,',','.') ?></td>
          <td>
            <?php if ($u['admin']): ?>
              <span class="badge badge-red"><i class="ti ti-shield-check" style="font-size:10px"></i> Admin</span>
            <?php else: ?>
              <span class="badge badge-muted">Üye</span>
            <?php endif; ?>
          </td>
          <td style="color:var(--text-muted);font-size:12px"><?= date('d.m.Y', strtotime($u['tarih'])) ?></td>
          <td>
            <div style="display:flex;gap:6px;flex-wrap:wrap;align-items:center">
              
              <form action="?panel=uyeler" method="POST" style="display:flex;gap:4px">
                <input type="hidden" name="uye_no" value="<?= $u['no'] ?>">
                <input type="number" name="miktar" step="0.01" placeholder="₺ ekle/çıkar"
                  style="width:110px;background:var(--surface3);border:1px solid var(--border2);color:var(--text);padding:5px 8px;font-size:12px;outline:none">
                <button type="submit" name="uye_bakiye" class="act-btn act-btn-gold"
                  title="Manuel bakiye ekle/çıkar"><i class="ti ti-coin"></i></button>
              </form>
              
              <?php if ($u['no'] != (int)$_SESSION['uye_no']): ?>
                <a href="?panel=uyeler&uye_admin_toggle=<?= $u['no'] ?>"
                   class="act-btn <?= $u['admin'] ? 'act-btn-red' : 'act-btn-muted' ?>"
                   onclick="return confirm('<?= $u['admin'] ? 'Admin yetkisini kaldırmak' : 'Bu üyeyi admin yapmak' ?> istediğinizden emin misiniz?')">
                  <i class="ti ti-shield<?= $u['admin'] ? '-off' : '' ?>"></i>
                  <?= $u['admin'] ? 'Admin Kaldır' : 'Admin Yap' ?>
                </a>
              <?php else: ?>
                <span class="act-btn act-btn-muted" style="opacity:.4;cursor:default">
                  <i class="ti ti-shield-check"></i> Sen
                </span>
              <?php endif; ?>
            </div>
          </td>
        </tr>
      <?php endforeach; ?>
      <?php if (empty($uyeler_list)): ?>
        <tr><td colspan="7" style="text-align:center;color:var(--text-muted);padding:2.5rem">Henüz üye yok.</td></tr>
      <?php endif; ?>
      </tbody>
    </table>
  </div>

  <?php endif; ?>

  </div>
</div>
</div>

<script>
function initUpload(inputId, previewId, placeholderId, boxId) {
    const input = document.getElementById(inputId);
    const preview = document.getElementById(previewId);
    const ph = document.getElementById(placeholderId);
    const box = document.getElementById(boxId);
    if (!input) return;

    function showPreview(file) {
        if (!file || !file.type.startsWith('image/')) return;
        const reader = new FileReader();
        reader.onload = e => {
            preview.src = e.target.result;
            preview.style.display = 'block';
            if (ph) ph.style.display = 'none';
            const alt = document.getElementById('editResimAlt');
            if (alt) alt.style.display = 'none';
        };
        reader.readAsDataURL(file);
    }

    input.addEventListener('change', () => {
        if (input.files[0]) showPreview(input.files[0]);
    });

    if (box) {
        box.addEventListener('dragover', e => { e.preventDefault(); box.classList.add('drag-over'); });
        box.addEventListener('dragleave', () => box.classList.remove('drag-over'));
        box.addEventListener('drop', e => {
            e.preventDefault();
            box.classList.remove('drag-over');
            if (e.dataTransfer.files[0]) {
                const dt = new DataTransfer();
                dt.items.add(e.dataTransfer.files[0]);
                input.files = dt.files;
                showPreview(e.dataTransfer.files[0]);
            }
        });
    }
}

initUpload('resimAdd',  'previewAdd',  'phAdd',  'uploadBoxAdd');
initUpload('resimEdit', 'previewEdit', 'phEdit', 'uploadBoxEdit');
</script>
</body>
</html>
