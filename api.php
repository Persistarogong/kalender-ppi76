<?php
// API Infaq Kalender 2027 – Pesantren Persis Tarogong (SQLite, tanpa dependensi)
declare(strict_types=1);
error_reporting(0);
$DATA = __DIR__ . '/data';
if (!is_dir($DATA)) { @mkdir($DATA, 0750, true); }
if (!is_file($DATA.'/.htaccess')) { @file_put_contents($DATA.'/.htaccess', "Require all denied\nDeny from all\n"); }
if (!is_dir($DATA.'/proofs')) { @mkdir($DATA.'/proofs', 0750, true); }
if (!is_dir($DATA.'/sess')) { @mkdir($DATA.'/sess', 0750, true); }
session_save_path($DATA.'/sess');
session_name('ikal');
session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>!empty($_SERVER['HTTPS']),'httponly'=>true,'samesite'=>'Strict']);

const INFAQ_MIN = 50000, DISKON = 7000, KG_EKS = 0.25, MAX_QTY = 100, EXP_H = 48;
$PROV = ["Jawa Barat"=>1,"Aceh"=>4,"Sumatera Utara"=>3,"Sumatera Barat"=>3,"Riau"=>3,"Kepulauan Riau"=>3,"Jambi"=>3,"Sumatera Selatan"=>3,"Bangka Belitung"=>3,"Bengkulu"=>3,"Lampung"=>3,"DKI Jakarta"=>2,"Banten"=>2,"Jawa Tengah"=>2,"DI Yogyakarta"=>2,"Jawa Timur"=>3,"Bali"=>3,"Nusa Tenggara Barat"=>4,"Nusa Tenggara Timur"=>4,"Kalimantan Barat"=>4,"Kalimantan Tengah"=>4,"Kalimantan Selatan"=>4,"Kalimantan Timur"=>4,"Kalimantan Utara"=>4,"Sulawesi Utara"=>4,"Gorontalo"=>4,"Sulawesi Tengah"=>4,"Sulawesi Barat"=>4,"Sulawesi Selatan"=>4,"Sulawesi Tenggara"=>4,"Maluku"=>5,"Maluku Utara"=>5,"Papua"=>5,"Papua Barat"=>5,"Papua Selatan"=>5,"Papua Tengah"=>5,"Papua Pegunungan"=>5,"Papua Barat Daya"=>5];
$SVC = ['ez'=>['name'=>'J&T EZ (reguler)','f'=>.93,'days'=>[[1,2],[2,3],[3,5],[4,7],[6,10]]],'eco'=>['name'=>'J&T Economy','f'=>.8,'days'=>[[3,4],[4,5],[5,7],[6,9],[9,14]]]];
$SLOTS = ['08.00–10.00','10.00–12.00','13.00–15.00'];
$STAT = ['Menunggu bayar','Menunggu verifikasi','Dibayar','Dikemas','Dikirim','Siap diambil','Selesai','Kedaluwarsa'];

function out($d, int $c = 200): void { http_response_code($c); header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store'); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; }
function fail(string $m, int $c = 400): void { out(['error'=>$m], $c); }
function db(): PDO {
  global $DATA; static $p = null; if ($p) return $p;
  $p = new PDO('sqlite:'.$DATA.'/app.db'); $p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
  $p->exec("CREATE TABLE IF NOT EXISTS orders(no TEXT PRIMARY KEY, ts INTEGER, status TEXT, data TEXT)");
  $p->exec("CREATE TABLE IF NOT EXISTS infaq(id TEXT PRIMARY KEY, ts INTEGER, data TEXT)");
  $p->exec("CREATE TABLE IF NOT EXISTS settings(k TEXT PRIMARY KEY, v TEXT)");
  $p->exec("CREATE TABLE IF NOT EXISTS hits(ip TEXT, ts INTEGER, a TEXT)");
  return $p;
}
function setting(string $k, $def = null) { $s = db()->prepare("SELECT v FROM settings WHERE k=?"); $s->execute([$k]); $r = $s->fetchColumn(); return $r === false ? $def : json_decode($r, true); }
function setSetting(string $k, $v): void { db()->prepare("INSERT INTO settings(k,v) VALUES(?,?) ON CONFLICT(k) DO UPDATE SET v=excluded.v")->execute([$k, json_encode($v)]); }
function body(): array { $j = json_decode((string)file_get_contents('php://input'), true); return is_array($j) ? $j : []; }
function limit(string $a, int $max): void {
  $ip = $_SERVER['REMOTE_ADDR'] ?? '?'; $p = db(); $now = time();
  $p->prepare("DELETE FROM hits WHERE ts<?")->execute([$now-3600]);
  $s = $p->prepare("SELECT COUNT(*) FROM hits WHERE ip=? AND a=?"); $s->execute([$ip,$a]);
  if ((int)$s->fetchColumn() >= $max) fail('Terlalu banyak permintaan. Coba lagi nanti.', 429);
  $p->prepare("INSERT INTO hits VALUES(?,?,?)")->execute([$ip,$now,$a]);
}
function admin_only(): void { session_start(); if (empty($_SESSION['adm'])) fail('Perlu login admin', 401); }
function t(?string $s, int $n): string { return mb_substr(trim((string)$s), 0, $n); }
function waok(string $v): bool { return (bool)preg_match('/^(\+?62|0)8\d{8,12}$/', preg_replace('/[\s-]/','',$v)); }
function wan(string $v): string { return preg_replace('/\D/','',$v); }
function w4(string $v): string { return substr(wan($v), -4); }
function z1(): array { $z = setting('z1'); return (is_array($z) && count($z)===6) ? array_map('floatval',$z) : [0,9000,11000,20000,35000,80000]; }
function quote(string $s, int $zone, int $kg): ?array {
  global $SVC; if (!isset($SVC[$s]) || $zone<1) return null; $z = z1(); $f = $SVC[$s]['f'];
  $first = $z[$zone]*$f; $next = $z[$zone]*$f*.8; $d = $SVC[$s]['days'][min($zone-1, count($SVC[$s]['days'])-1)];
  return ['price'=>(int)(round(($first+($kg-1)*$next)/500)*500), 'etd'=>$d[0]===$d[1] ? $d[0].' hari' : $d[0].'–'.$d[1].' hari'];
}
function image_from_dataurl(string $u, int $max = 3000000): array {
  if (!preg_match('#^data:(image/(?:jpeg|png|webp));base64,([A-Za-z0-9+/=\s]+)$#', $u, $m)) fail('File harus berupa gambar (JPG/PNG).');
  $bin = base64_decode(preg_replace('/\s/','',$m[2]), true); if ($bin === false || strlen($bin) > $max) fail('Gambar terlalu besar.');
  $i = @getimagesizefromstring($bin); if (!$i || !in_array($i['mime'], ['image/jpeg','image/png','image/webp'], true)) fail('Gambar tidak valid.');
  return [$bin, ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$i['mime']], $i['mime']];
}
function save_img(string $name, string $bin, string $ext): string { global $DATA; $f = $name.'-'.bin2hex(random_bytes(6)).'.'.$ext; file_put_contents($DATA.'/proofs/'.$f, $bin); return $f; }
function send_img(string $f): void { global $DATA; $p = $DATA.'/proofs/'.basename($f); if (!is_file($p)) { http_response_code(404); exit; } $mt = mime_content_type($p); header('Content-Type: '.$mt); header('Cache-Control: private, max-age=300'); header('X-Content-Type-Options: nosniff'); readfile($p); exit; }
function load_order(string $no): ?array { $s = db()->prepare("SELECT data FROM orders WHERE no=?"); $s->execute([$no]); $r = $s->fetchColumn(); return $r ? json_decode($r, true) : null; }
function put_order(array $o): void { db()->prepare("INSERT INTO orders(no,ts,status,data) VALUES(?,?,?,?) ON CONFLICT(no) DO UPDATE SET status=excluded.status, data=excluded.data")->execute([$o['no'],$o['ts'],$o['status'],json_encode($o, JSON_UNESCAPED_UNICODE)]); }
function expire(): void { $r = db()->query("SELECT data FROM orders WHERE status='Menunggu bayar'")->fetchAll(PDO::FETCH_COLUMN); foreach ($r as $j) { $o = json_decode($j, true); if (($o['exp'] ?? 0) < time()*1000) { $o['status'] = 'Kedaluwarsa'; put_order($o); } } }
function pub(array $o): array { $x = $o; $x['hasBukti'] = !empty($o['buktiFile']); unset($x['buktiFile'], $x['bukti'], $x['note'], $x['hash']); $x['bukti'] = ''; return $x; }
function adm(array $o): array { $x = $o; $x['hasBukti'] = !empty($o['buktiFile']); $x['bukti'] = !empty($o['buktiFile']) ? 'api.php?a=proofimg&no='.rawurlencode($o['no']) : ''; unset($x['buktiFile']); return $x; }

$a = $_GET['a'] ?? '';
switch ($a) {
case 'config':
  out(['z1'=>z1(), 'qris'=>(bool)setting('qris'), 'qv'=>(int)setting('qv', 0), 'infaqMin'=>INFAQ_MIN]);
case 'qris':
  $f = setting('qris'); if (!$f) { http_response_code(404); exit; } send_img($f);
case 'order':
  limit('order', 15); $d = body();
  $nama = t($d['nama'] ?? '', 80); $wa = t($d['wa'] ?? '', 20); $email = t($d['email'] ?? '', 100);
  if (mb_strlen($nama) < 2) fail('Nama wajib diisi'); if (!waok($wa)) fail('Nomor WhatsApp tidak valid');
  if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) fail('Format email belum benar');
  $metode = ($d['metode'] ?? '') === 'ambil' ? 'ambil' : 'kirim'; $k = $metode === 'kirim';
  $qty = (int)($d['qty'] ?? 0); if ($qty < 1 || $qty > MAX_QTY) fail('Jumlah kalender 1–'.MAX_QTY);
  $same = !empty($d['same']); $penerima = $same ? $nama : t($d['penerima'] ?? '', 80); $hp = $same ? $wa : t($d['hp'] ?? '', 20);
  if (mb_strlen($penerima) < 2 || !waok($hp)) fail('Data penerima/pengambil belum benar');
  $kg = max(1, (int)ceil($qty * KG_EKS)); $ong = 0; $layanan = ''; $etd = ''; $prov = $kota = $kec = $alamat = $pos = ''; $pdate = $pslot = '';
  if ($k) {
    $prov = t($d['prov'] ?? '', 40); if (!isset($PROV[$prov])) fail('Provinsi tidak valid');
    $kota = t($d['kota'] ?? '', 60); $kec = t($d['kec'] ?? '', 60); $alamat = t($d['alamat'] ?? '', 300); $pos = t($d['pos'] ?? '', 5);
    if ($kota === '' || $kec === '' || $alamat === '' || !preg_match('/^\d{5}$/', $pos)) fail('Alamat pengiriman belum lengkap');
    $layanan = (string)($d['layanan'] ?? ''); $q = quote($layanan, $PROV[$prov], $kg); if (!$q) fail('Pilih layanan pengiriman');
    $ong = $q['price']; $etd = $q['etd'];
  } else {
    $pdate = (string)($d['pdate'] ?? ''); $pslot = (string)($d['pslot'] ?? '');
    $ok = false; $t0 = new DateTime('today');
    for ($i = 1, $n = 0; $n < 14 && $i < 60; $i++) { $x = (clone $t0)->modify("+$i day"); if ((int)$x->format('w') !== 0) { $n++; if ($x->format('Y-m-d') === $pdate) $ok = true; } }
    if (!$ok || !in_array($pslot, $SLOTS, true)) fail('Jadwal pengambilan tidak valid');
  }
  $dis = min($ong, DISKON * $qty);
  $infaq = (($d['infaqMode'] ?? 'min') === 'min') ? INFAQ_MIN * $qty : (int)($d['infaqVal'] ?? 0);
  if ($infaq < INFAQ_MIN * $qty || $infaq > 100000000) fail('Infaq minimal Rp '.number_format(INFAQ_MIN*$qty,0,',','.'));
  $sebagai = in_array($d['sebagai'] ?? '', ['Umum / Jama’ah','Wali santri','Alumni','Lembaga / instansi','Lainnya'], true) ? $d['sebagai'] : 'Umum / Jama’ah';
  $p = db(); $p->exec('BEGIN IMMEDIATE');
  $max = 0; foreach ($p->query("SELECT no FROM orders")->fetchAll(PDO::FETCH_COLUMN) as $no) $max = max($max, (int)substr($no, 6));
  $used = []; foreach ($p->query("SELECT data FROM orders WHERE status IN ('Menunggu bayar','Menunggu verifikasi')")->fetchAll(PDO::FETCH_COLUMN) as $j) { $used[(int)(json_decode($j, true)['kode'] ?? 0)] = 1; }
  do { $kode = random_int(101, 999); } while (isset($used[$kode]));
  $base = $infaq + $ong - $dis; $total = (int)(ceil($base/1000)*1000) + $kode; $now = time();
  $o = ['no'=>'KAL27-'.str_pad((string)($max+1), 4, '0', STR_PAD_LEFT), 'ts'=>$now*1000, 'nama'=>$nama, 'wa'=>$wa, 'email'=>$email, 'sebagai'=>$sebagai, 'metode'=>$metode, 'penerima'=>$penerima, 'hp'=>$hp,
    'prov'=>$prov, 'kota'=>$kota, 'kec'=>$kec, 'alamat'=>$alamat, 'pos'=>$pos, 'catatan'=>t($d['catatan'] ?? '', 300), 'qty'=>$qty, 'kg'=>$kg, 'kurir'=>$k ? 'jnt' : '', 'layanan'=>$layanan, 'etd'=>$etd, 'pdate'=>$pdate, 'pslot'=>$pslot,
    'ongkir'=>$ong, 'diskon'=>$dis, 'infaq'=>$infaq, 'base'=>$base, 'kode'=>$kode, 'total'=>$total, 'exp'=>($now+EXP_H*3600)*1000, 'via'=>'QRIS', 'buktiFile'=>'', 'buktiAt'=>0, 'tolak'=>'', 'paidAt'=>0, 'status'=>'Menunggu bayar', 'bayar'=>'Belum', 'resi'=>'', 'note'=>''];
  put_order($o); $p->exec('COMMIT'); out(pub($o));
case 'cek':
  limit('cek', 60); $d = body(); expire(); $o = load_order(strtoupper(t($d['no'] ?? '', 20)));
  if (!$o || w4($o['wa']) !== w4((string)($d['w4'] ?? '')) || strlen(w4((string)($d['w4'] ?? ''))) < 4) fail('Pesanan tidak ditemukan. Periksa nomor pesanan dan 4 digit akhir WhatsApp.', 404);
  out(pub($o));
case 'proof':
  limit('proof', 20); $d = body(); $o = load_order(strtoupper(t($d['no'] ?? '', 20)));
  if (!$o || w4($o['wa']) !== w4((string)($d['w4'] ?? ''))) fail('Pesanan tidak ditemukan', 404);
  if (!in_array($o['status'], ['Menunggu bayar','Menunggu verifikasi'], true)) fail('Pesanan ini tidak bisa menerima bukti lagi');
  [$bin, $ext] = image_from_dataurl((string)($d['img'] ?? ''));
  $o['buktiFile'] = save_img($o['no'], $bin, $ext); $o['buktiAt'] = time()*1000; $o['status'] = 'Menunggu verifikasi'; $o['tolak'] = ''; put_order($o); out(pub($o));
case 'infaq':
  limit('infaq', 15); $d = body(); $nama = t($d['nama'] ?? '', 80); if (mb_strlen($nama) < 2) fail('Nama wajib diisi');
  [$bin, $ext] = image_from_dataurl((string)($d['img'] ?? ''));
  $p = db(); $max = 0; foreach ($p->query("SELECT id FROM infaq")->fetchAll(PDO::FETCH_COLUMN) as $id) $max = max($max, (int)substr($id, 4));
  $id = 'INF-'.str_pad((string)($max+1), 4, '0', STR_PAD_LEFT);
  $row = ['id'=>$id, 'ts'=>time()*1000, 'nama'=>$nama, 'file'=>save_img($id, $bin, $ext), 'dicatat'=>false];
  $p->prepare("INSERT INTO infaq VALUES(?,?,?)")->execute([$id, $row['ts'], json_encode($row)]); out(['ok'=>true, 'id'=>$id]);
case 'login':
  limit('login', 10); $d = body(); $c = @json_decode((string)@file_get_contents($DATA.'/admin.json'), true);
  if (!$c || !password_verify((string)($d['pw'] ?? ''), $c['hash'] ?? '')) { usleep(400000); fail('Kata sandi salah', 401); }
  session_start(); session_regenerate_id(true); $_SESSION['adm'] = 1; out(['ok'=>true]);
case 'logout': session_start(); $_SESSION = []; session_destroy(); out(['ok'=>true]);
case 'me': session_start(); out(['admin'=>!empty($_SESSION['adm'])]);
case 'orders': admin_only(); expire(); $r = db()->query("SELECT data FROM orders ORDER BY ts DESC")->fetchAll(PDO::FETCH_COLUMN); out(array_map(fn($j) => adm(json_decode($j, true)), $r));
case 'update':
  admin_only(); $d = body(); $o = load_order((string)($d['no'] ?? '')); if (!$o) fail('Tidak ditemukan', 404);
  if (isset($d['status']) && in_array($d['status'], $STAT, true)) $o['status'] = $d['status'];
  if (isset($d['bayar']) && in_array($d['bayar'], ['Belum','Lunas'], true)) $o['bayar'] = $d['bayar'];
  foreach (['resi'=>60, 'note'=>500, 'tolak'=>300] as $f => $n) if (isset($d[$f])) $o[$f] = t($d[$f], $n);
  if (isset($d['paidAt'])) $o['paidAt'] = (int)$d['paidAt'];
  put_order($o); out(adm($o));
case 'proofimg': admin_only(); $o = load_order((string)($_GET['no'] ?? '')); if (!$o || empty($o['buktiFile'])) { http_response_code(404); exit; } send_img($o['buktiFile']);
case 'infaq_list': admin_only(); $r = db()->query("SELECT data FROM infaq ORDER BY ts DESC")->fetchAll(PDO::FETCH_COLUMN); out(array_map(function($j){ $x = json_decode($j, true); $x['bukti'] = 'api.php?a=infproof&id='.rawurlencode($x['id']); unset($x['file']); return $x; }, $r));
case 'infproof': admin_only(); $s = db()->prepare("SELECT data FROM infaq WHERE id=?"); $s->execute([(string)($_GET['id'] ?? '')]); $j = $s->fetchColumn(); if (!$j) { http_response_code(404); exit; } send_img(json_decode($j, true)['file']);
case 'infaq_mark': admin_only(); $d = body(); $s = db()->prepare("SELECT data FROM infaq WHERE id=?"); $s->execute([(string)($d['id'] ?? '')]); $j = $s->fetchColumn(); if (!$j) fail('Tidak ditemukan', 404); $x = json_decode($j, true); $x['dicatat'] = !empty($d['dicatat']); db()->prepare("UPDATE infaq SET data=? WHERE id=?")->execute([json_encode($x), $x['id']]); out(['ok'=>true]);
case 'chpw':
  admin_only(); limit('chpw', 10); $d = body(); $c = @json_decode((string)@file_get_contents($DATA.'/admin.json'), true); $n = (string)($d['new'] ?? '');
  if (!$c || !password_verify((string)($d['old'] ?? ''), $c['hash'] ?? '')) { usleep(400000); fail('Kata sandi lama salah', 403); }
  if (strlen($n) < 8) fail('Kata sandi baru minimal 8 karakter');
  if (file_put_contents($DATA.'/admin.json', json_encode(['hash'=>password_hash($n, PASSWORD_DEFAULT)]), LOCK_EX) === false) fail('Gagal menyimpan', 500);
  out(['ok'=>true]);
case 'save_settings':
  admin_only(); $d = body(); $z = $d['z1'] ?? null;
  if (is_array($z) && count($z) === 5) { $zz = [0]; foreach ($z as $v) { $v = (int)$v; if ($v < 1000 || $v > 500000) fail('Tarif zona tidak wajar'); $zz[] = $v; } setSetting('z1', $zz); }
  if (!empty($d['qrisImg'])) { [$bin, $ext] = image_from_dataurl((string)$d['qrisImg'], 4000000); setSetting('qris', save_img('qris', $bin, $ext)); setSetting('qv', time()); }
  out(['ok'=>true, 'z1'=>z1(), 'qris'=>(bool)setting('qris'), 'qv'=>(int)setting('qv', 0)]);
default: fail('Tidak dikenal', 404);
}
