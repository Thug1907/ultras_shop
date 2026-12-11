<?php
session_start();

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

$logged_in  = isset($_SESSION['uye_no']);
$uye_no     = $logged_in ? (int)$_SESSION['uye_no'] : 0;
$uye_ad     = $logged_in ? $_SESSION['uye_ad']  : '';
$uye_admin  = $logged_in ? (bool)$_SESSION['uye_admin'] : false;

$bakiye = 0.00;
if ($logged_in) {
    $st = $pdo->prepare('SELECT bakiye FROM uyeler WHERE no = ?');
    $st->execute([$uye_no]);
    $row = $st->fetch();
    if ($row) {
        $bakiye = (float)$row['bakiye'];
        $_SESSION['bakiye'] = $bakiye;
    }
}

if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

function cart_total_items(): int {
    return array_sum($_SESSION['cart']);
}

$page = $_GET['page'] ?? 'shop';
$cat  = $_GET['cat']  ?? 'all';

if (in_array($page, ['checkout','profile','success']) && !$logged_in) {
    $page = 'auth';
}

if ($page === 'checkout' && empty($_SESSION['cart'])) {
    $page = 'cart';
}

$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

function set_flash(string $msg, string $type = 'ok'): void {
    $_SESSION['flash'] = ['msg' => $msg, 'type' => $type];
}

if (isset($_POST['login_submit'])) {
    $username = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    $st = $pdo->prepare('SELECT * FROM uyeler WHERE ad=? OR mail=? LIMIT 1');
    $st->execute([$username, $username]);
    $uye = $st->fetch();
    if ($uye && password_verify($password, $uye['sifre'])) {
        session_regenerate_id(true);
        $_SESSION['uye_no']    = $uye['no'];
        $_SESSION['uye_ad']    = $uye['ad'];
        $_SESSION['uye_admin'] = (bool)$uye['admin'];
        $_SESSION['bakiye']    = (float)$uye['bakiye'];
        set_flash('Hoş geldin, '.$uye['ad'].'!');
        if ((bool)$uye['admin']) {
            header('Location: admin.php'); exit;
        }
        header('Location: ?page=shop'); exit;
    }
    set_flash('Kullanıcı adı veya şifre hatalı.', 'error');
    header('Location: ?page=auth'); exit;
}

if (isset($_POST['register_submit'])) {
    $reg_ad    = trim($_POST['reg_username'] ?? '');
    $reg_mail  = trim($_POST['reg_email']    ?? '');
    $reg_sifre = $_POST['reg_password']      ?? '';
    if (mb_strlen($reg_ad) < 3 || mb_strlen($reg_ad) > 50) {
        set_flash('Kullanıcı adı 3 ile 50 karakter arasında olmalı.', 'error');
        header('Location: ?page=auth'); exit;
    }
    if (!filter_var($reg_mail, FILTER_VALIDATE_EMAIL) || mb_strlen($reg_mail) > 100) {
        set_flash('Geçerli bir e-posta adresi girin (örnek: ad@ornek.com).', 'error');
        header('Location: ?page=auth'); exit;
    }
    if (mb_strlen($reg_sifre) < 6) {
        set_flash('Şifre en az 6 karakter olmalı.', 'error');
        header('Location: ?page=auth'); exit;
    }
    $st = $pdo->prepare('SELECT no FROM uyeler WHERE ad=? OR mail=?');
    $st->execute([$reg_ad, $reg_mail]);
    if ($st->fetch()) {
        set_flash('Bu kullanıcı adı veya e-posta zaten kayıtlı.', 'error');
        header('Location: ?page=auth'); exit;
    }
    $hash = password_hash($reg_sifre, PASSWORD_DEFAULT);
    $st = $pdo->prepare('INSERT INTO uyeler (ad, mail, sifre) VALUES (?,?,?)');
    $st->execute([$reg_ad, $reg_mail, $hash]);
    set_flash('Hesabın oluşturuldu! Giriş yapabilirsin.');
    header('Location: ?page=auth'); exit;
}

if (isset($_GET['action']) && $_GET['action'] === 'logout') {
    session_destroy();
    header('Location: ?page=auth'); exit;
}

if (isset($_POST['add_to_cart'])) {
    $pid = (int)($_POST['product_id'] ?? 0);
    if ($pid > 0) {
        $st = $pdo->prepare('SELECT stok FROM urunler WHERE no=?');
        $st->execute([$pid]);
        $p = $st->fetch();
        if ($p && $p['stok'] > 0) {
            $mevcut = $_SESSION['cart'][$pid] ?? 0;
            if ($mevcut < $p['stok']) {
                $_SESSION['cart'][$pid] = $mevcut + 1;
                set_flash('Ürün sepete eklendi.');
            } else {
                set_flash('Stok yetersiz.', 'error');
            }
        } else {
            set_flash('Bu ürün stokta yok.', 'error');
        }
    }
    header('Location: ?page=shop&cat='.$cat); exit;
}

if (isset($_GET['cart_action'])) {
    $pid    = (int)($_GET['id'] ?? 0);
    $action = $_GET['cart_action'];
    if ($pid > 0 && isset($_SESSION['cart'][$pid])) {
        if ($action === 'increase') {
            $st = $pdo->prepare('SELECT stok FROM urunler WHERE no=?');
            $st->execute([$pid]);
            $p = $st->fetch();
            if ($p && $_SESSION['cart'][$pid] < $p['stok']) {
                $_SESSION['cart'][$pid]++;
            } else {
                set_flash('Stok yetersiz.', 'error');
            }
        } elseif ($action === 'decrease') {
            $_SESSION['cart'][$pid]--;
            if ($_SESSION['cart'][$pid] <= 0) unset($_SESSION['cart'][$pid]);
        } elseif ($action === 'remove') {
            unset($_SESSION['cart'][$pid]);
        }
    }
    header('Location: ?page=cart'); exit;
}

if (isset($_POST['apply_coupon'])) {
    $kod = strtoupper(trim($_POST['coupon_code'] ?? ''));
    $st  = $pdo->prepare('SELECT * FROM kuponlar WHERE kod=? AND aktif=1 LIMIT 1');
    $st->execute([$kod]);
    $kupon = $st->fetch();
    if ($kupon) {
        $_SESSION['kupon'] = $kupon;
        set_flash('Kupon uygulandı: -₺'.$kupon['indirim']);
    } else {
        unset($_SESSION['kupon']);
        set_flash('Geçersiz veya kullanılmış kupon kodu.', 'error');
    }
    header('Location: ?page=cart'); exit;
}

if (isset($_POST['load_balance']) && $logged_in) {
    $amount = (float)($_POST['amount'] ?? 0);
    if ($amount >= 5 && $amount <= 50000) {
        $pdo->prepare('INSERT INTO bakiye_talepleri (uye_no, miktar, durum, tarih) VALUES (?, ?, "beklemede", NOW())')
            ->execute([$uye_no, $amount]);
        set_flash('₺'.number_format($amount,2,',','.').' yükleme talebiniz alındı. Admin onayından sonra bakiyenize eklenecektir.');
    } else {
        set_flash('Yükleme tutarı en az ₺5, en fazla ₺50.000 olmalı.', 'error');
    }
    header('Location: ?page=profile#balance'); exit;
}

if (isset($_POST['place_order']) && $logged_in) {
    $name    = trim($_POST['name']    ?? '');
    $surname = trim($_POST['surname'] ?? '');
    $email   = trim($_POST['email']   ?? '');
    $address = trim($_POST['address'] ?? '');
    $city    = trim($_POST['city']    ?? '');
    $phone   = trim($_POST['phone']   ?? '');
    $method  = ($_POST['payment_method'] ?? 'balance') === 'cod' ? 'kapida' : 'bakiye';

    if (empty($name)||empty($surname)||empty($address)||empty($city)||empty($phone)||empty($email)) {
        set_flash('Lütfen tüm teslimat bilgilerini doldurun.', 'error');
        header('Location: ?page=checkout'); exit;
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        set_flash('Geçerli bir e-posta adresi girin (örnek: ad@ornek.com).', 'error');
        header('Location: ?page=checkout'); exit;
    }
    if (!preg_match('/^[0-9+\s()-]{10,20}$/', $phone)) {
        set_flash('Telefon numarası 10-20 karakter olmalı ve yalnızca rakam, +, boşluk, parantez veya tire içermeli.', 'error');
        header('Location: ?page=checkout'); exit;
    }
    if (mb_strlen($name) > 50 || mb_strlen($surname) > 50 || mb_strlen($city) > 50) {
        set_flash('Ad, soyad ve şehir en fazla 50 karakter olabilir.', 'error');
        header('Location: ?page=checkout'); exit;
    }
    if (empty($_SESSION['cart'])) {
        header('Location: ?page=cart'); exit;
    }

    $pids = array_keys($_SESSION['cart']);
    $placeholders = implode(',', array_fill(0, count($pids), '?'));
    $st = $pdo->prepare("SELECT no, fiyat, stok FROM urunler WHERE no IN ($placeholders)");
    $st->execute($pids);
    $urunler_map = [];
    foreach ($st->fetchAll() as $r) $urunler_map[$r['no']] = $r;

    $ara_toplam = 0;
    foreach ($_SESSION['cart'] as $pid => $adet) {
        if (!isset($urunler_map[$pid])) { set_flash('Sepette geçersiz ürün.','error'); header('Location: ?page=cart'); exit; }
        if ($urunler_map[$pid]['stok'] < $adet) { set_flash($urunler_map[$pid]['no'].' nolu üründe yeterli stok yok.','error'); header('Location: ?page=cart'); exit; }
        $ara_toplam += $urunler_map[$pid]['fiyat'] * $adet;
    }

    $kargo     = 49.00;
    $indirim   = 0.00;
    $kupon_obj = $_SESSION['kupon'] ?? null;
    if ($kupon_obj) {
        $indirim = (float)$kupon_obj['indirim'];
        if ($kupon_obj['limit'] > 0 && $ara_toplam >= $kupon_obj['limit']) {
            $indirim = 0.00;
        }
    }
    $toplam = max(0, $ara_toplam - $indirim) + $kargo + ($method === 'kapida' ? 15.00 : 0);

    if ($method === 'bakiye') {
        $st = $pdo->prepare('SELECT bakiye FROM uyeler WHERE no=?');
        $st->execute([$uye_no]);
        $mevcut_bakiye = (float)$st->fetchColumn();
        if ($mevcut_bakiye < $toplam) {
            set_flash('Bakiyeniz yetersiz. Lütfen bakiye yükleyin.', 'error');
            header('Location: ?page=checkout'); exit;
        }
    }

    $siparis_kodu = 'US-'.strtoupper(substr(md5(uniqid()), 0, 6));

    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare('INSERT INTO siparisler (uye_no,kod,ad,soyad,adres,sehir,tel,mail,toplam,tip) VALUES (?,?,?,?,?,?,?,?,?,?)');
        $st->execute([$uye_no,$siparis_kodu,$name,$surname,$address,$city,$phone,$email,$toplam,$method]);
        $siparis_no = (int)$pdo->lastInsertId();

        foreach ($_SESSION['cart'] as $pid => $adet) {
            $fiyat = (float)$urunler_map[$pid]['fiyat'];
            $pdo->prepare('INSERT INTO detay (siparis_no,urun_no,adet,fiyat) VALUES (?,?,?,?)')->execute([$siparis_no,$pid,$adet,$fiyat]);
            $pdo->prepare('UPDATE urunler SET stok = stok - ? WHERE no = ?')->execute([$adet,$pid]);
        }

        if ($method === 'bakiye') {
            $pdo->prepare('UPDATE uyeler SET bakiye = bakiye - ? WHERE no = ?')->execute([$toplam, $uye_no]);
        }

        $pdo->commit();

        if ($kupon_obj) {
            $pdo->prepare('UPDATE kuponlar SET aktif=0 WHERE kod=?')->execute([$kupon_obj['kod']]);
        }

        unset($_SESSION['cart'], $_SESSION['kupon']);
        $_SESSION['last_order'] = ['kod' => $siparis_kodu, 'toplam' => $toplam];
        header('Location: ?page=success'); exit;

    } catch (Exception $e) {
        $pdo->rollBack();
        set_flash('Sipariş oluşturulurken hata: '.$e->getMessage(), 'error');
        header('Location: ?page=checkout'); exit;
    }
}

$urunler = [];
if ($page === 'shop') {
    if ($cat === 'all') {
        $st = $pdo->query('SELECT * FROM urunler ORDER BY tarih DESC');
    } else {
        $st = $pdo->prepare('SELECT * FROM urunler WHERE kat=? ORDER BY tarih DESC');
        $st->execute([$cat]);
    }
    $urunler = $st->fetchAll();
}

$cart_items   = [];
$cart_subtotal = 0;
$cart_kupon_indirim = 0;
if (($page === 'cart' || $page === 'checkout') && !empty($_SESSION['cart'])) {
    $pids = array_keys($_SESSION['cart']);
    $ph = implode(',', array_fill(0, count($pids), '?'));
    $st = $pdo->prepare("SELECT * FROM urunler WHERE no IN ($ph)");
    $st->execute($pids);
    foreach ($st->fetchAll() as $u) {
        $adet = $_SESSION['cart'][$u['no']];
        $satir_toplam = (float)$u['fiyat'] * $adet;
        $cart_subtotal += $satir_toplam;
        $cart_items[] = array_merge($u, ['adet' => $adet, 'satir_toplam' => $satir_toplam]);
    }
    $kupon_obj = $_SESSION['kupon'] ?? null;
    if ($kupon_obj) {
        $cart_kupon_indirim = (float)$kupon_obj['indirim'];
    }
}
$kargo            = 49.00;
$cart_kargo       = ($cart_subtotal >= 500) ? 0.00 : $kargo; 
$cod_fee          = 0.00; 
$cart_total       = max(0, $cart_subtotal - $cart_kupon_indirim) + $cart_kargo;

$siparis_gecmisi = [];
$bekleyen_bakiye_talepleri = [];
if ($page === 'profile' && $logged_in) {
    $st = $pdo->prepare('SELECT * FROM siparisler WHERE uye_no=? ORDER BY tarih DESC');
    $st->execute([$uye_no]);
    $siparis_gecmisi = $st->fetchAll();

    try {
        $st2 = $pdo->prepare('SELECT * FROM bakiye_talepleri WHERE uye_no=? ORDER BY tarih DESC LIMIT 10');
        $st2->execute([$uye_no]);
        $bekleyen_bakiye_talepleri = $st2->fetchAll();
    } catch (Exception $e) {
        $bekleyen_bakiye_talepleri = [];
    }
}

$last_order = $_SESSION['last_order'] ?? null;
if ($page === 'success' && !$last_order) {
    $page = 'shop'; 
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
<title>UltrasStore — Tribün Ekipmanları</title>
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
  --green:#22C55E;
}
body{background:var(--black);color:var(--text);font-family:'Barlow',sans-serif;min-height:100vh}
a{text-decoration:none;color:inherit}
button, input[type="submit"]{cursor:pointer}

nav{background:rgba(10,10,10,.97);border-bottom:2px solid var(--red);padding:0 1.5rem;display:flex;align-items:center;justify-content:space-between;height:60px;position:sticky;top:0;z-index:100}
.logo{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:24px;letter-spacing:2px;text-transform:uppercase;cursor:pointer;display:flex;align-items:center;gap:6px}
.logo span{color:var(--red)}
.nav-right{display:flex;align-items:center;gap:10px}
.balance-badge{background:var(--surface2);border:1px solid var(--border2);padding:6px 14px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:13px;letter-spacing:1px;display:flex;align-items:center;gap:6px}
.balance-badge i{color:var(--gold)}
.balance-amount{color:var(--gold)}

.nav-balance-add-btn{background:transparent;border:1px solid var(--gold);color:var(--gold);padding:6px 12px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:12px;letter-spacing:1px;text-transform:uppercase;display:flex;align-items:center;gap:4px;transition:all .15s}
.nav-balance-add-btn:hover{background:var(--gold);color:var(--black)}

.cart-btn{background:var(--red);color:#fff;border:none;padding:8px 16px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:13px;letter-spacing:1.5px;text-transform:uppercase;display:flex;align-items:center;gap:8px;clip-path:polygon(6px 0%,100% 0%,calc(100% - 6px) 100%,0% 100%);transition:background .15s}
.cart-btn:hover{background:var(--red-light)}
.cart-count{background:#fff;color:var(--red);border-radius:50%;width:18px;height:18px;font-size:10px;display:flex;align-items:center;justify-content:center;font-weight:900;font-family:'Barlow Condensed',sans-serif}

.user-btn-wrapper{display:flex;align-items:center;gap:8px}
.username-display{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:14px;color:var(--text);letter-spacing:0.5px}
.user-btn{background:var(--surface2);border:1px solid var(--border2);color:var(--text-muted);width:36px;height:36px;display:flex;align-items:center;justify-content:center;font-size:17px;transition:all .15s}
.user-btn:hover, .user-btn.logged-in{border-color:var(--red);color:var(--red)}

.php-alert{background:var(--surface2);border:1px solid var(--gold);padding:11px 18px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:13px;letter-spacing:1px;text-transform:uppercase;display:flex;align-items:center;gap:8px;margin:1rem 1.5rem 0}
.php-alert.error{border-color:var(--red)}
.php-alert.error i{color:var(--red)}
.php-alert i{font-size:16px;color:var(--gold)}

.auth-container{max-width:400px;margin:4rem auto;padding:2rem;background:var(--surface2);border:1px solid var(--border);position:relative}
.auth-title{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:22px;text-transform:uppercase;letter-spacing:1px;margin-bottom:1.5rem;color:var(--red);border-bottom:1px solid var(--border);padding-bottom:8px}
.auth-form{display:flex;flex-direction:column;gap:1rem}

.shop-header{background:var(--surface);border-bottom:3px solid var(--red);padding:2rem 1.5rem;position:relative;overflow:hidden}
.shop-header::after{content:'ULTRAS';position:absolute;right:5%;top:50%;transform:translateY(-50%);font-size:120px;opacity:.03;font-family:'Barlow Condensed',sans-serif;font-weight:900;pointer-events:none;color:var(--red);white-space:nowrap}
.shop-header h1{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:42px;text-transform:uppercase;line-height:.95}
.shop-header h1 em{font-style:normal;color:var(--gold)}
.shop-header p{color:var(--text-muted);font-size:14px;margin-top:8px}

.filters{padding:1rem 1.5rem;background:var(--surface2);border-bottom:1px solid var(--border);display:flex;gap:8px;flex-wrap:wrap;align-items:center}
.filter-chip{background:var(--surface3);border:1px solid var(--border);color:var(--text-muted);font-family:'Barlow Condensed',sans-serif;font-weight:600;font-size:11px;letter-spacing:1.5px;text-transform:uppercase;padding:6px 14px;transition:all .15s}
.filter-chip:hover,.filter-chip.active{background:var(--red);color:#fff}

.products{padding:1.5rem;display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:14px}
.product-card{background:var(--surface2);border:1px solid var(--border);overflow:hidden;transition:border-color .2s,transform .15s;position:relative}
.product-card:hover{border-color:var(--red);transform:translateY(-2px)}
.p-badge{position:absolute;top:10px;left:0;background:var(--red);color:#fff;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:9px;letter-spacing:2px;text-transform:uppercase;padding:3px 9px;z-index:1}
.p-badge.gold{background:var(--gold);color:var(--black)}
.p-img{height:190px;display:flex;align-items:center;justify-content:center;background:var(--surface3);font-size:54px;overflow:hidden}
.p-img img{width:100%;height:100%;object-fit:cover;display:block}
.p-info{padding:12px 14px}
.p-cat{font-size:10px;letter-spacing:2px;text-transform:uppercase;color:var(--text-muted);margin-bottom:3px}
.p-name{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:16px;text-transform:uppercase}
.p-desc{font-size:11px;color:var(--text-muted);margin-top:3px;margin-bottom:10px}
.p-footer{display:flex;align-items:center;justify-content:space-between;border-top:1px solid var(--border);padding-top:10px}
.p-price{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:20px;color:var(--gold)}
.p-price s{font-size:12px;color:var(--text-muted);margin-right:4px;font-weight:400}
.p-stock{font-size:9px;color:var(--text-muted);letter-spacing:1px;text-transform:uppercase;margin-top:3px}
.p-stock.low{color:#E8A020}
.p-stock.out{color:var(--red)}
.add-btn{background:var(--red);border:none;color:#fff;width:32px;height:32px;display:flex;align-items:center;justify-content:center;font-size:17px;clip-path:polygon(4px 0%,100% 0%,calc(100% - 4px) 100%,0% 100%);transition:background .15s}
.add-btn:hover{background:var(--red-light)}
.add-btn:disabled{background:var(--surface3);color:var(--text-muted);cursor:not-allowed;clip-path:none}

.page-header{padding:1.5rem;border-bottom:1px solid var(--border);background:var(--surface)}
.page-title{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:28px;text-transform:uppercase;letter-spacing:1px;position:relative;padding-left:14px}
.page-title::before{content:'';position:absolute;left:0;top:3px;bottom:3px;width:4px;background:var(--red)}

.cart-layout{display:grid;grid-template-columns:1fr 340px;gap:0;min-height:60vh}
.cart-main{padding:1.5rem;border-right:1px solid var(--border)}
.cart-sidebar{padding:1.5rem;background:var(--surface)}

.cart-item{display:flex;gap:12px;padding:14px 0;border-bottom:1px solid var(--border);align-items:center}
.ci-img{width:54px;height:54px;background:var(--surface3);display:flex;align-items:center;justify-content:center;font-size:24px;flex-shrink:0;border:1px solid var(--border)}
.ci-name{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:14px;text-transform:uppercase}
.ci-price{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:16px;color:var(--gold)}
.ci-qty{display:flex;align-items:center;gap:6px;margin-left:auto}
.qty-btn{width:26px;height:26px;background:var(--surface3);border:1px solid var(--border);color:var(--text);font-size:14px;display:flex;align-items:center;justify-content:center;transition:all .15s}
.qty-btn:hover{background:var(--red);border-color:var(--red)}
.qty-val{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:14px;min-width:22px;text-align:center}
.ci-del{background:transparent;border:none;color:var(--text-muted);font-size:16px;margin-left:8px;transition:color .15s;display:flex}
.ci-del:hover{color:var(--red)}
.cart-empty-state{text-align:center;padding:4rem 1rem;color:var(--text-muted)}
.cart-empty-state .icon{font-size:52px;opacity:.25;display:block;margin-bottom:12px}

.sum-title{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:16px;text-transform:uppercase;letter-spacing:1px;margin-bottom:1rem;padding-bottom:10px;border-bottom:1px solid var(--border)}
.sum-row{display:flex;justify-content:space-between;font-size:13px;margin-bottom:8px}
.sum-row-label{color:var(--text-muted)}
.sum-row-val{font-family:'Barlow Condensed',sans-serif;font-weight:700}
.sum-row.free .sum-row-val{color:var(--green)}
.sum-row.ship .sum-row-val{color:var(--text-muted)}
.sum-total{display:flex;justify-content:space-between;align-items:center;padding-top:12px;border-top:1px solid var(--border);margin-top:6px}
.sum-total-label{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:15px;text-transform:uppercase}
.sum-total-val{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:26px;color:var(--gold)}

.coupon-row{display:flex;gap:6px;margin:1rem 0}
.coupon-input{flex:1;background:var(--surface3);border:1px solid var(--border2);color:var(--text);padding:9px 12px;font-family:'Barlow',sans-serif;font-size:13px;outline:none;transition:border-color .15s}
.coupon-input:focus{border-color:var(--red)}
.coupon-btn{background:var(--surface3);border:1px solid var(--border2);color:var(--text-muted);padding:9px 14px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:11px;letter-spacing:2px;text-transform:uppercase;transition:all .15s}
.coupon-btn:hover{border-color:var(--gold);color:var(--gold)}
.coupon-msg{font-size:12px;margin-top:-4px;margin-bottom:6px}

.checkout-btn{display:block;width:100%;background:var(--red);color:#fff;border:none;padding:14px;font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:15px;letter-spacing:2px;text-transform:uppercase;transition:background .2s;margin-top:1rem;clip-path:polygon(8px 0%,100% 0%,calc(100% - 8px) 100%,0% 100%);display:flex;align-items:center;justify-content:center;gap:8px;text-align:center;}
.checkout-btn:hover{background:var(--red-light)}
.checkout-btn:disabled{background:var(--surface3);color:var(--text-muted);cursor:not-allowed;clip-path:none}
.back-btn{background:transparent;border:1px solid var(--border2);color:var(--text-muted);padding:11px 18px;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:12px;letter-spacing:2px;text-transform:uppercase;transition:all .15s;display:inline-flex;align-items:center;gap:6px;margin-top:10px}
.back-btn:hover{border-color:var(--text);color:var(--text)}

.checkout-layout{display:grid;grid-template-columns:1fr 340px;gap:0;min-height:60vh}
.checkout-main{padding:1.5rem;border-right:1px solid var(--border)}
.checkout-sidebar{padding:1.5rem;background:var(--surface)}

.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:1.25rem}
.form-group{display:flex;flex-direction:column;gap:5px}
.form-group.full{grid-column:1/-1}
.form-label{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:10px;letter-spacing:2px;text-transform:uppercase;color:var(--text-muted)}
.form-input,.form-select{background:var(--surface3);border:1px solid var(--border2);color:var(--text);padding:10px 13px;font-family:'Barlow',sans-serif;font-size:14px;outline:none;transition:border-color .15s;width:100%}
.form-input:focus,.form-select:focus{border-color:var(--red)}

.pay-methods{display:flex;flex-direction:column;gap:10px;margin:1.25rem 0}
.pay-opt{background:var(--surface2);border:1px solid var(--border);padding:.9rem 1.1rem;display:flex;align-items:center;gap:10px;transition:border-color .15s}
.pay-opt.active,.pay-opt:hover{border-color:var(--red)}
.pay-opt input[type=radio]{accent-color:var(--red);width:15px;height:15px;flex-shrink:0}
.pay-opt-name{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:14px;text-transform:uppercase}
.pay-opt-sub{font-size:11px;color:var(--text-muted);margin-top:2px}
.pay-opt-right{margin-left:auto;font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:14px}
.pay-opt-right.green{color:var(--green)}

.success-page{text-align:center;padding:4rem 1.5rem;max-width:520px;margin:0 auto}
.success-icon{font-size:72px;display:block;margin-bottom:20px}
.success-title{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:38px;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px}
.success-order{font-size:22px;color:var(--gold);font-family:'Barlow Condensed',sans-serif;font-weight:900;margin-bottom:8px}
.success-sub{font-size:14px;color:var(--text-muted);line-height:1.6;max-width:380px;margin:0 auto 2rem}
.success-steps{display:flex;flex-direction:column;gap:8px;margin:1.5rem 0;text-align:left;max-width:340px;margin-left:auto;margin-right:auto}
.suc-step{display:flex;align-items:center;gap:12px;background:var(--surface2);border:1px solid var(--border);padding:.75rem 1rem;font-size:13px;color:var(--text-muted)}
.suc-step i{color:var(--red);font-size:18px;flex-shrink:0}

.profile-page{max-width:480px;margin:0 auto;padding:1.5rem}
.profile-card{background:var(--surface2);border:1px solid var(--border);padding:1.5rem;margin-bottom:1rem}
.pcard-title{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:16px;text-transform:uppercase;letter-spacing:1px;margin-bottom:1rem;padding-bottom:8px;border-bottom:1px solid var(--border);display:flex;align-items:center;gap:6px}
.balance-display{display:flex;align-items:center;gap:12px;padding:.75rem 0}
.balance-display .icon{font-size:32px}
.balance-display .amount{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:36px;color:var(--gold)}
.balance-display .label{font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:var(--text-muted)}
.add-balance-row{display:flex;gap:6px;margin-top:.75rem}
.add-balance-input{flex:1;background:var(--surface3);border:1px solid var(--border2);color:var(--text);padding:9px 12px;font-family:'Barlow',sans-serif;font-size:14px;outline:none;transition:border-color .15s}
.add-balance-input:focus{border-color:var(--gold)}
.add-balance-btn{background:var(--gold);border:none;color:var(--black);padding:9px 16px;font-family:'Barlow Condensed',sans-serif;font-weight:800;font-size:12px;letter-spacing:2px;text-transform:uppercase;transition:opacity .15s}
.add-balance-btn:hover{opacity:.85}
.order-history{display:flex;flex-direction:column;gap:8px}
.order-row{display:flex;justify-content:space-between;align-items:center;padding:.75rem 0;border-bottom:1px solid var(--border)}
.order-row:last-child{border-bottom:none}
.order-no{font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:13px;text-transform:uppercase;letter-spacing:.5px}
.order-date{font-size:11px;color:var(--text-muted);margin-top:2px}
.order-amount{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:16px;color:var(--gold)}
.order-status{font-size:10px;letter-spacing:1.5px;text-transform:uppercase;margin-top:2px;text-align:right}
.no-orders{text-align:center;color:var(--text-muted);font-size:13px;padding:2rem}

footer{background:var(--surface);border-top:1px solid var(--border);padding:1.25rem 1.5rem;display:flex;justify-content:space-between;align-items:center;margin-top:3rem}
.footer-logo{font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:16px;letter-spacing:2px;text-transform:uppercase}
.footer-logo span{color:var(--red)}
.footer-copy{font-size:11px;color:var(--text-muted)}

@media(max-width:700px){
  nav{padding:0 0.75rem;gap:5px;}
  .logo{font-size:18px;letter-spacing:1px;}
  .nav-right{gap:6px;}
  .balance-badge{padding:6px 8px;font-size:11px;}
  .cart-btn{padding:8px 10px;font-size:11px;letter-spacing:0.5px;}
  .cart-layout,.checkout-layout{grid-template-columns:1fr}
  .cart-sidebar,.checkout-sidebar{border-top:1px solid var(--border)}
  .form-grid{grid-template-columns:1fr}
  .products{grid-template-columns:repeat(auto-fill,minmax(155px,1fr));gap:10px}
}
</style>
</head>
<body>

<nav>
  <a href="?page=shop" class="logo">ULTRAS<span>STORE</span></a>
  <div class="nav-right">
    <?php if ($logged_in): ?>
    <div class="balance-badge">
      <i class="ti ti-wallet"></i>
      <span class="balance-amount">₺<?= number_format($bakiye, 2, ',', '.') ?></span>
    </div>
    <a href="?page=profile#balance" class="nav-balance-add-btn" title="Hızlı Bakiye Yükle">
      <i class="ti ti-square-plus"></i> Bakiye Yükle
    </a>
    <?php if ($uye_admin): ?>
    <a href="admin.php" class="nav-balance-add-btn" title="Admin Paneli" style="border-color:var(--red);color:var(--red)">
      <i class="ti ti-shield-check"></i> Admin
    </a>
    <?php endif; ?>
    <?php endif; ?>

    <a href="?page=cart" class="cart-btn">
      <i class="ti ti-shopping-cart"></i>
      Sepet
      <span class="cart-count"><?= cart_total_items() ?></span>
    </a>

    <div class="user-btn-wrapper">
      <?php if ($logged_in): ?>
        <span class="username-display"><?= htmlspecialchars($uye_ad) ?></span>
        <a href="?page=profile" class="user-btn logged-in" title="Profil"><i class="ti ti-user"></i></a>
      <?php else: ?>
        <a href="?page=auth" class="user-btn" title="Giriş Yap"><i class="ti ti-user"></i></a>
      <?php endif; ?>
    </div>
  </div>
</nav>

<?php if ($flash): ?>
<div class="php-alert <?= $flash['type'] === 'error' ? 'error' : '' ?>">
  <i class="ti ti-<?= $flash['type'] === 'error' ? 'alert-circle' : 'circle-check' ?>"></i>
  <?= htmlspecialchars($flash['msg']) ?>
</div>
<?php endif; ?>

<?php if ($page === 'auth'): ?>
<div class="auth-container">
  <div class="auth-title">Hesap İşlemleri</div>

  <form action="?page=auth" method="POST" class="auth-form" style="margin-bottom:2rem">
    <div class="form-group">
      <label class="form-label">Kullanıcı Adı veya E-Posta</label>
      <input type="text" name="username" class="form-input" placeholder="ultras_taraftar" required>
    </div>
    <div class="form-group">
      <label class="form-label">Şifre</label>
      <input type="password" name="password" class="form-input" placeholder="••••••••" required>
    </div>
    <button type="submit" name="login_submit" class="checkout-btn">
      <i class="ti ti-login"></i> Giriş Yap
    </button>
  </form>

  <div class="auth-title">Yeni Hesap Oluştur</div>

  <form action="?page=auth" method="POST" class="auth-form">
    <div class="form-group">
      <label class="form-label">Kullanıcı Adı</label>
      <input type="text" name="reg_username" class="form-input" placeholder="ultras_taraftar" required>
    </div>
    <div class="form-group">
      <label class="form-label">E-Posta Adresi</label>
      <input type="email" name="reg_email" class="form-input" placeholder="tribun@ultras.com" required>
    </div>
    <div class="form-group">
      <label class="form-label">Şifre</label>
      <input type="password" name="reg_password" class="form-input" placeholder="••••••••" required>
    </div>
    <button type="submit" name="register_submit" class="checkout-btn">
      <i class="ti ti-user-plus"></i> Kayıt Ol
    </button>
  </form>
</div>

<?php elseif ($page === 'shop'): ?>
<div class="shop-header">
  <h1>TRİBÜN <em>EKİPMANLARI</em></h1>
  <p>Meşale, atkı, fişek, sis ve daha fazlası — gerçek taraftara profesyonel ekipman.</p>
</div>

<div class="filters">
  <?php
  $cats = [
    'all'     => 'Tümü',
    'meşale'       => '🔥 Meşale',
    'atkı'         => '🧣 Atkı',
    'bayrak'       => '🚩 Bayrak',
    'sticker'      => '🏷️ Sticker',
    'tshirt'       => '👕 T-Shirt',
    'maske'        => '😷 Maske',
    'fişek'        => '🎆 Fişek',
    'sis'          => '💨 Sis',
    'roma kandili' => '🕯️ Roma Kandili',
    'pankart'      => '📢 Pankart',
  ];
  foreach ($cats as $key => $label): ?>
    <a href="?page=shop&cat=<?= $key ?>" class="filter-chip <?= $cat===$key ? 'active' : '' ?>"><?= $label ?></a>
  <?php endforeach; ?>
</div>

<div class="products">
  <?php if (empty($urunler)): ?>
    <div style="grid-column:1/-1;text-align:center;padding:4rem;color:var(--text-muted)">Bu kategoride ürün bulunamadı.</div>
  <?php else: foreach ($urunler as $u): ?>
    <div class="product-card">
      <?php if ($u['stok'] > 0 && $u['stok'] <= 10): ?>
        <div class="p-badge gold">SON STOK</div>
      <?php endif; ?>

      <div class="p-img">
        <?php
          $rpath = 'uploads/urunler/' . ($u['ikon'] ?? 'yok.jpg');
          if (($u['ikon'] ?? 'yok.jpg') !== 'yok.jpg' && file_exists(__DIR__ . '/' . $rpath)):
        ?>
          <img src="<?= htmlspecialchars($rpath) ?>" alt="<?= htmlspecialchars($u['ad']) ?>">
        <?php else: ?>
          <span style="font-size:36px;opacity:.3">📦</span>
        <?php endif; ?>
      </div>
      <div class="p-info">
        <div class="p-cat"><?= htmlspecialchars($u['kat']) ?></div>
        <div class="p-name"><?= htmlspecialchars($u['ad']) ?></div>
        <?php if ($u['ozet']): ?>
          <div class="p-desc"><?= htmlspecialchars(mb_strimwidth($u['ozet'], 0, 60, '…')) ?></div>
        <?php endif; ?>
        <div class="p-footer">
          <div>
            <div class="p-price">
              ₺<?= number_format($u['fiyat'],2,',','.') ?>
            </div>
            <?php if ($u['stok'] <= 0): ?>
              <div class="p-stock out">Stokta yok</div>
            <?php elseif ($u['stok'] <= 10): ?>
              <div class="p-stock low">Son <?= $u['stok'] ?> adet</div>
            <?php else: ?>
              <div class="p-stock"><?= $u['stok'] ?> adet mevcut</div>
            <?php endif; ?>
          </div>
          <form action="?page=shop&cat=<?= $cat ?>" method="POST">
            <input type="hidden" name="product_id" value="<?= $u['no'] ?>">
            <button type="submit" name="add_to_cart" class="add-btn" <?= $u['stok'] <= 0 ? 'disabled' : '' ?>>
              <i class="ti ti-square-plus"></i>
            </button>
          </form>
        </div>
      </div>
    </div>
  <?php endforeach; endif; ?>
</div>

<footer>
  <div class="footer-logo">ULTRAS<span>STORE</span></div>
  <span class="footer-copy">© 2026 UltrasStore — Tüm hakları saklıdır.</span>
</footer>

<?php elseif ($page === 'cart'): ?>
<div class="page-header">
  <div class="page-title">Sepetim</div>
</div>
<div class="cart-layout">
  <div class="cart-main">
    <?php if (empty($cart_items)): ?>
      <div class="cart-empty-state">
        <span class="icon"><i class="ti ti-shopping-cart-off"></i></span>
        Sepetiniz boş.
      </div>
    <?php else: foreach ($cart_items as $item): ?>
      <div class="cart-item">
        <div class="ci-img">📦</div>
        <div style="flex:1">
          <div class="ci-name"><?= htmlspecialchars($item['ad']) ?></div>
          <div class="ci-price">₺<?= number_format($item['fiyat'],2,',','.') ?></div>
        </div>
        <div class="ci-qty">
          <a href="?page=cart&cart_action=decrease&id=<?= $item['no'] ?>" class="qty-btn">−</a>
          <span class="qty-val"><?= $item['adet'] ?></span>
          <a href="?page=cart&cart_action=increase&id=<?= $item['no'] ?>" class="qty-btn">+</a>
        </div>
        <a href="?page=cart&cart_action=remove&id=<?= $item['no'] ?>" class="ci-del"><i class="ti ti-trash"></i></a>
      </div>
    <?php endforeach; endif; ?>
  </div>

  <div class="cart-sidebar">
    <div class="sum-title">Özet</div>

    <form action="?page=cart" method="POST" class="coupon-row">
      <input class="coupon-input" type="text" name="coupon_code" placeholder="İndirim kodu..."
             value="<?= isset($_SESSION['kupon']) ? htmlspecialchars($_SESSION['kupon']['kod']) : '' ?>">
      <button type="submit" name="apply_coupon" class="coupon-btn">Uygula</button>
    </form>

    <div class="sum-row">
      <span class="sum-row-label">Ara Toplam</span>
      <span class="sum-row-val">₺<?= number_format($cart_subtotal,2,',','.') ?></span>
    </div>
    <?php if ($cart_kupon_indirim > 0): ?>
    <div class="sum-row free">
      <span class="sum-row-label">Kupon İndirimi</span>
      <span class="sum-row-val">−₺<?= number_format($cart_kupon_indirim,2,',','.') ?></span>
    </div>
    <?php endif; ?>
    <div class="sum-row <?= $cart_kargo == 0 ? 'free' : 'ship' ?>">
      <span class="sum-row-label">Kargo</span>
      <span class="sum-row-val"><?= $cart_kargo == 0 ? 'ÜCRETSİZ' : '₺'.number_format($cart_kargo,2,',','.') ?></span>
    </div>
    <div class="sum-total">
      <span class="sum-total-label">Toplam</span>
      <span class="sum-total-val">₺<?= number_format($cart_total,2,',','.') ?></span>
    </div>

    <?php if (!empty($cart_items)): ?>
      <?php if ($logged_in): ?>
        <a href="?page=checkout" class="checkout-btn">
          <i class="ti ti-arrow-right"></i> Ödemeye Geç
        </a>
      <?php else: ?>
        <a href="?page=auth" class="checkout-btn">
          <i class="ti ti-login"></i> Giriş Yap &amp; Devam Et
        </a>
      <?php endif; ?>
    <?php endif; ?>
    <a href="?page=shop" class="back-btn"><i class="ti ti-arrow-left"></i> Alışverişe Devam</a>
  </div>
</div>

<?php elseif ($page === 'checkout'): ?>
<div class="page-header">
  <div class="page-title">Ödeme</div>
</div>
<?php
  $checkout_kupon = $_SESSION['kupon']['indirim'] ?? 0;
  $checkout_sub   = $cart_subtotal - $checkout_kupon;
  $checkout_kargo = ($cart_subtotal >= 500) ? 0 : 49;
?>
<form action="?page=checkout" method="POST" class="checkout-layout">
  <div class="checkout-main">
    <div style="margin-bottom:1.25rem">
      <div class="sum-title" style="margin-bottom:1rem">Teslimat Bilgileri</div>
      <div class="form-grid">
        <div class="form-group"><label class="form-label">Ad *</label><input class="form-input" type="text" name="name" required placeholder="Adınız"></div>
        <div class="form-group"><label class="form-label">Soyad *</label><input class="form-input" type="text" name="surname" required placeholder="Soyadınız"></div>
        <div class="form-group full"><label class="form-label">E-Posta *</label><input class="form-input" type="email" name="email" required placeholder="email@örnek.com"></div>
        <div class="form-group full"><label class="form-label">Adres *</label><input class="form-input" type="text" name="address" required placeholder="Mahalle, cadde, sokak..."></div>
        <div class="form-group"><label class="form-label">İl *</label>
          <select class="form-select" name="city" required>
            <option value="">İl seçin…</option>
            <?php foreach (['İstanbul','Ankara','İzmir','Bursa','Adana','Antalya','Kocaeli','Gaziantep','Konya','Diyarbakır'] as $il): ?>
              <option><?= $il ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="form-group"><label class="form-label">Telefon *</label><input class="form-input" type="tel" name="phone" placeholder="05XX XXX XX XX" required></div>
      </div>
    </div>

    <div class="sum-title">Ödeme Yöntemi</div>
    <div class="pay-methods">
      <label class="pay-opt active">
        <input type="radio" name="payment_method" value="balance" checked>
        <div>
          <div class="pay-opt-name">Bakiye ile Öde</div>
          <div class="pay-opt-sub">Mevcut bakiyeniz: ₺<?= number_format($bakiye,2,',','.') ?></div>
        </div>
        <span class="pay-opt-right green">₺<?= number_format($bakiye,2,',','.') ?></span>
      </label>
      <label class="pay-opt">
        <input type="radio" name="payment_method" value="cod">
        <div>
          <div class="pay-opt-name">Kapıda Ödeme</div>
          <div class="pay-opt-sub">Nakit veya kart ile kapıda ödeme</div>
        </div>
        <span class="pay-opt-right" style="color:var(--text-muted);font-size:12px">+₺15,00</span>
      </label>
    </div>

    <div style="display:flex;gap:10px;padding-top:1rem;border-top:1px solid var(--border)">
      <a href="?page=cart" class="back-btn"><i class="ti ti-arrow-left"></i> Sepete Dön</a>
      <button type="submit" name="place_order" class="checkout-btn" style="margin-top:0;flex:1">
        <i class="ti ti-shield-check"></i> Siparişi Tamamla
      </button>
    </div>
  </div>

  <div class="checkout-sidebar">
    <div class="sum-title">Sipariş Özeti</div>
    <?php foreach ($cart_items as $item): ?>
    <div style="display:flex;align-items:center;gap:10px;padding:8px 0;border-bottom:1px solid var(--border)">
      <span style="flex:1;font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:13px;text-transform:uppercase">
        <?= htmlspecialchars($item['ad']) ?> ×<?= $item['adet'] ?>
      </span>
      <span style="font-family:'Barlow Condensed',sans-serif;font-weight:900;color:var(--gold)">
        ₺<?= number_format($item['satir_toplam'],2,',','.') ?>
      </span>
    </div>
    <?php endforeach; ?>
    <div style="margin-top:1rem;padding-top:1rem;border-top:1px solid var(--border)">
      <div class="sum-row"><span class="sum-row-label">Ara Toplam</span><span class="sum-row-val">₺<?= number_format($cart_subtotal,2,',','.') ?></span></div>
      <?php if ($checkout_kupon > 0): ?>
      <div class="sum-row free"><span class="sum-row-label">Kupon</span><span class="sum-row-val">−₺<?= number_format($checkout_kupon,2,',','.') ?></span></div>
      <?php endif; ?>
      <div class="sum-row ship"><span class="sum-row-label">Kargo</span><span class="sum-row-val"><?= $checkout_kargo == 0 ? 'ÜCRETSİZ' : '₺'.number_format($checkout_kargo,2,',','.') ?></span></div>
      <div class="sum-total" style="margin-top:.75rem">
        <span class="sum-total-label">Toplam</span>
        <span class="sum-total-val">₺<?= number_format(max(0,$checkout_sub)+$checkout_kargo,2,',','.') ?></span>
      </div>
    </div>
  </div>
</form>

<?php elseif ($page === 'success'): ?>
<div class="success-page">
  <span class="success-icon">✅</span>
  <div class="success-title">Sipariş Alındı!</div>
  <div class="success-order">#<?= htmlspecialchars($last_order['kod']) ?></div>
  <p class="success-sub">Siparişin başarıyla oluşturuldu. En kısa sürede kargoya verilecek.</p>

  <div class="success-steps">
    <div class="suc-step"><i class="ti ti-circle-check"></i><span><strong>Sipariş Alındı</strong> — Ödemen onaylandı</span></div>
    <div class="suc-step"><i class="ti ti-package" style="color:#E8A020"></i><span><strong>Hazırlanıyor</strong> — Ekibimiz hazırlıyor</span></div>
  </div>

  <a href="?page=shop" class="checkout-btn" style="margin:0 auto;max-width:280px">
    <i class="ti ti-shopping-bag"></i> Alışverişe Devam
  </a>
</div>
<?php unset($_SESSION['last_order']); ?>

<?php elseif ($page === 'profile'): ?>
<div class="page-header">
  <div class="page-title">Profil & Bakiye</div>
</div>
<div class="profile-page">

  <div class="profile-card" id="balance">
    <div class="pcard-title"><i class="ti ti-wallet" style="color:var(--gold)"></i> Bakiyem</div>
    <div class="balance-display">
      <span class="icon">💰</span>
      <div>
        <span class="amount">₺<?= number_format($bakiye,2,',','.') ?></span>
        <span class="label">mevcut bakiye</span>
      </div>
    </div>
    <form action="?page=profile" method="POST" class="add-balance-row">
      <input class="add-balance-input" type="number" name="amount" placeholder="Yüklenecek tutar (₺)" min="5" step="0.01" required>
      <button type="submit" name="load_balance" class="add-balance-btn">Yükle</button>
    </form>

    <?php if (!empty($bekleyen_bakiye_talepleri)): ?>
    <div style="margin-top:1rem;border-top:1px solid var(--border);padding-top:.85rem">
      <div style="font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:11px;letter-spacing:1.5px;text-transform:uppercase;color:var(--text-muted);margin-bottom:.5rem">
        Yükleme Geçmişi
      </div>
      <?php foreach ($bekleyen_bakiye_talepleri as $t): ?>
        <div style="display:flex;justify-content:space-between;align-items:center;padding:7px 0;border-bottom:1px solid var(--border)">
          <div>
            <span style="font-family:'Barlow Condensed',sans-serif;font-weight:900;font-size:15px;color:var(--gold)">
              ₺<?= number_format($t['miktar'],2,',','.') ?>
            </span>
            <span style="font-size:11px;color:var(--text-muted);margin-left:8px">
              <?= date('d.m.Y H:i', strtotime($t['tarih'])) ?>
            </span>
          </div>
          <?php
            $durum_map = [
              'beklemede'   => ['label'=>'Beklemede',  'color'=>'#E8A020'],
              'onaylandi'   => ['label'=>'Onaylandı',  'color'=>'#22C55E'],
              'reddedildi'  => ['label'=>'Reddedildi', 'color'=>'#FF5070'],
            ];
            $d = $durum_map[$t['durum']] ?? ['label'=>$t['durum'],'color'=>'#8A8780'];
          ?>
          <span style="font-family:'Barlow Condensed',sans-serif;font-weight:700;font-size:11px;letter-spacing:1px;text-transform:uppercase;color:<?= $d['color'] ?>">
            <?= $d['label'] ?>
          </span>
        </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <div class="profile-card">
    <div class="pcard-title"><i class="ti ti-receipt" style="color:var(--red)"></i> Sipariş Geçmişi</div>
    <div class="order-history">
      <?php if (empty($siparis_gecmisi)): ?>
        <div class="no-orders">Henüz sipariş vermediniz.</div>
      <?php else: foreach ($siparis_gecmisi as $s): ?>
        <div class="order-row">
          <div>
            <div class="order-no">#<?= htmlspecialchars($s['kod']) ?></div>
            <div class="order-date"><?= date('d.m.Y', strtotime($s['tarih'])) ?></div>
          </div>
          <div style="text-align:right">
            <div class="order-amount">₺<?= number_format($s['toplam'],2,',','.') ?></div>
            <div class="order-status" style="color:<?= durum_color($s['durum']) ?>">
              <?= durum_label($s['durum']) ?>
            </div>
          </div>
        </div>
      <?php endforeach; endif; ?>
    </div>
  </div>

  <a href="?action=logout" class="back-btn" style="border-color:var(--red);color:var(--red);margin-right:10px">
    <i class="ti ti-logout"></i> Çıkış Yap
  </a>
  <a href="?page=shop" class="back-btn"><i class="ti ti-arrow-left"></i> Mağazaya Dön</a>
</div>

<?php endif; ?>

<script>
// Tercih: son seçilen ürün kategorisi localStorage'da saklanır,
// uygulama yeniden açıldığında otomatik uygulanır.
(function () {
  var KEY = 'ultras_kategori';
  var p = new URLSearchParams(location.search);
  if ((p.get('page') || 'shop') !== 'shop') return;
  try {
    var cat = p.get('cat');
    if (cat === null) {
      var saved = localStorage.getItem(KEY);
      // flash mesajı varsa (ör. giriş sonrası) yönlendirip mesajı kaybetmeyelim
      if (saved && saved !== 'all' && !document.querySelector('.php-alert')) {
        location.replace('?page=shop&cat=' + encodeURIComponent(saved));
        return;
      }
    } else {
      localStorage.setItem(KEY, cat);
    }
  } catch (e) { /* localStorage kapalıysa sessizce devam et */ }
})();
</script>
</body>
</html>
