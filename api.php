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
$PROV = ["Jawa Barat"=>3, "DKI Jakarta"=>5, "Banten"=>7, "Jawa Tengah"=>8, "DI Yogyakarta"=>8, "Jawa Timur"=>9, "Bali"=>10, "Nusa Tenggara Barat"=>10, "Nusa Tenggara Timur"=>13, "Aceh"=>11, "Sumatera Utara"=>11, "Sumatera Barat"=>11, "Riau"=>11, "Kepulauan Riau"=>11, "Jambi"=>11, "Sumatera Selatan"=>11, "Bangka Belitung"=>11, "Bengkulu"=>11, "Lampung"=>11, "Kalimantan Barat"=>12, "Kalimantan Tengah"=>12, "Kalimantan Selatan"=>12, "Kalimantan Timur"=>12, "Kalimantan Utara"=>12, "Sulawesi Utara"=>13, "Gorontalo"=>13, "Sulawesi Tengah"=>13, "Sulawesi Barat"=>13, "Sulawesi Selatan"=>13, "Sulawesi Tenggara"=>13, "Maluku"=>14, "Maluku Utara"=>14, "Papua"=>14, "Papua Barat"=>14, "Papua Selatan"=>14, "Papua Tengah"=>14, "Papua Pegunungan"=>14, "Papua Barat Daya"=>14];
$KOTA = ["Jawa Barat"=>["garut"=>1, "bandung"=>2, "bandung barat"=>2, "cimahi"=>2, "sumedang"=>2, "tasikmalaya"=>3, "cirebon"=>3, "karawang"=>3, "ciamis"=>3, "banjar"=>3, "pangandaran"=>3, "kuningan"=>3, "majalengka"=>3, "indramayu"=>3, "subang"=>3, "purwakarta"=>3, "cianjur"=>3, "sukabumi"=>4, "bogor"=>6, "depok"=>6, "bekasi"=>6], "Banten"=>["tangerang"=>6, "tangerang selatan"=>6, "serang"=>7, "cilegon"=>7, "pandeglang"=>7, "lebak"=>7]];
$TLAB = ["Garut", "Bandung & sekitar", "Jabar timur/utara (Tasikmalaya, Cirebon, Karawang, dll)", "Sukabumi", "DKI Jakarta", "Bogor, Depok, Bekasi, Tangerang", "Banten lainnya (Serang, dll)", "Jawa Tengah & DIY", "Jawa Timur", "Bali & Nusa Tenggara", "Sumatera", "Kalimantan", "Sulawesi & NTT", "Maluku & Papua"];
$TPRICE = [0, 7000, 8000, 10000, 11000, 12000, 13000, 15000, 17000, 20000, 26000, 33000, 40000, 41000, 96000];
$SVC = ['ez'=>['name'=>'J&T EZ (reguler)','f'=>1.0,'min'=>1,'days'=>[[1,2],[1,2],[2,3],[2,3],[2,3],[2,3],[2,4],[3,5],[3,5],[4,6],[5,7],[6,9],[6,9],[9,14]]],'eco'=>['name'=>'J&T Economy','f'=>0.7,'min'=>10,'days'=>[[3,4],[3,4],[3,4],[3,4],[3,4],[3,4],[3,4],[3,4],[3,4],[4,6],[5,8],[6,9],[7,10],[10,15]]]];
const NEXTF = 1.0;
$SLOTS = ['08.00–10.00','10.00–12.00','13.00–15.00'];
$STAT = ['Menunggu bayar','Menunggu verifikasi','Dibayar','Dikemas','Dikirim','Siap diambil','Selesai','Kedaluwarsa','Dibatalkan'];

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
function tiers(): array { global $TPRICE; $z = setting('tiers'); return (is_array($z) && count($z)===15) ? array_map('floatval',$z) : array_map('floatval',$TPRICE); }
function norm_kota(string $s): string { $s = mb_strtolower($s); $s = preg_replace('/\b(kabupaten|kab\.?|kota|adm\.?|administrasi)\b/u', ' ', $s); $s = preg_replace('/[^a-z0-9 ]+/u', ' ', $s); return trim(preg_replace('/\s+/', ' ', $s)); }
function tier_of(string $prov, string $kota): int { global $PROV, $KOTA; $t = $PROV[$prov] ?? 0; if ($t && isset($KOTA[$prov])) { $k = norm_kota($kota); if (isset($KOTA[$prov][$k])) return $KOTA[$prov][$k]; } return $t; }
function quote(string $s, int $zone, int $kg): ?array {
  global $SVC; if (!isset($SVC[$s]) || $zone<1 || $zone>14 || $zone < $SVC[$s]['min']) return null; $z = tiers(); $f = $SVC[$s]['f'];
  $first = $z[$zone]*$f; $next = $z[$zone]*$f*NEXTF; $d = $SVC[$s]['days'][$zone-1];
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
function put_order(array $o): void { sheet_queue($o); db()->prepare("INSERT INTO orders(no,ts,status,data) VALUES(?,?,?,?) ON CONFLICT(no) DO UPDATE SET status=excluded.status, data=excluded.data")->execute([$o['no'],$o['ts'],$o['status'],json_encode($o, JSON_UNESCAPED_UNICODE)]); }
function expire(): void { $r = db()->query("SELECT data FROM orders WHERE status='Menunggu bayar'")->fetchAll(PDO::FETCH_COLUMN); foreach ($r as $j) { $o = json_decode($j, true); if (($o['via'] ?? '') !== 'Tunai' && ($o['exp'] ?? 0) < time()*1000) { $o['status'] = 'Kedaluwarsa'; put_order($o); } } }
function pub(array $o): array { $x = $o; $x['hasBukti'] = !empty($o['buktiFile']); unset($x['buktiFile'], $x['buktiHash'], $x['bukti'], $x['note'], $x['hash']); $x['bukti'] = ''; return $x; }
function adm(array $o): array { $x = $o; $x['hasBukti'] = !empty($o['buktiFile']); $x['bukti'] = !empty($o['buktiFile']) ? 'api.php?a=proofimg&no='.rawurlencode($o['no']) : ''; unset($x['buktiFile'], $x['buktiHash']); return $x; }

// ---- Sinkron Google Sheets (Apps Script web app milik admin; satu arah: aplikasi -> Sheet) ----
$SHEETQ = [];
function sheet_cfg(): ?array { $c = setting('sheet'); return (is_array($c) && !empty($c['url']) && !empty($c['token'])) ? $c : null; }
function sheet_cols(): array { return ['No Pesanan','Waktu pesan','Status','Pembayaran','Nama','WhatsApp','Email','Sebagai','Metode','Penerima','HP penerima','Provinsi','Kota/Kab','Kecamatan','Alamat','Kode pos','Layanan','Estimasi','Jadwal ambil','Jumlah (eks)','Berat (kg)','Ongkir','Diskon','Infaq','Kode unik','Total transfer','Dibayar pada','Bukti transfer','Konfirmasi otomatis','No resi','Catatan pemesan','Catatan admin','Alasan ditolak','Alasan dibatalkan','Cara bayar']; }
function sheet_textcols(): array { return [1,5,10,15,18,26]; }
function sheet_fmt(int $ms): string { if ($ms <= 0) return ''; $d = new DateTime('@'.intdiv($ms, 1000)); $d->setTimezone(new DateTimeZone('Asia/Jakarta')); return $d->format('Y-m-d H:i:s'); }
function sheet_row(array $o): array {
  $jd = $o['metode'] === 'ambil' ? trim(($o['pdate'] ?? '').' '.($o['pslot'] ?? '')) : '';
  return [$o['no'], sheet_fmt((int)$o['ts']), $o['status'], $o['bayar'], $o['nama'], $o['wa'], $o['email'], $o['sebagai'] ?? '', $o['metode'] === 'ambil' ? 'Ambil di pesantren' : 'Dikirim', $o['penerima'], $o['hp'],
    $o['prov'], $o['kota'], $o['kec'], $o['alamat'], $o['pos'], $o['layanan'], $o['etd'], $jd, (int)$o['qty'], (int)$o['kg'], (int)$o['ongkir'], (int)$o['diskon'], (int)$o['infaq'], (int)$o['kode'], (int)$o['total'],
    sheet_fmt((int)($o['paidAt'] ?? 0)), !empty($o['buktiFile']) ? 'Ada' : 'Belum', !empty($o['auto']['ok']) ? 'Ya' : '', $o['resi'] ?? '', $o['catatan'] ?? '', $o['note'] ?? '', $o['tolak'] ?? '', $o['batal'] ?? '', $o['via'] ?? ''];
}
function sheet_post(array $c, array $payload): array {
  if (!function_exists('curl_init')) return [false, 'curl tidak tersedia di server'];
  $payload['token'] = $c['token']; $payload['cols'] = sheet_cols(); $payload['text'] = sheet_textcols();
  $h = curl_init($c['url']);
  curl_setopt_array($h, [CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>json_encode($payload, JSON_UNESCAPED_UNICODE), CURLOPT_HTTPHEADER=>['Content-Type: text/plain;charset=utf-8'], CURLOPT_RETURNTRANSFER=>true, CURLOPT_FOLLOWLOCATION=>true, CURLOPT_MAXREDIRS=>5, CURLOPT_CONNECTTIMEOUT=>8, CURLOPT_TIMEOUT=>40, CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS=>CURLPROTO_HTTPS]);
  $r = curl_exec($h); $err = curl_error($h); $code = (int)curl_getinfo($h, CURLINFO_RESPONSE_CODE); curl_close($h);
  if ($r === false) return [false, 'Gagal terhubung: '.$err];
  $j = json_decode((string)$r, true);
  if (!is_array($j)) return [false, 'Balasan Apps Script tidak dikenali (HTTP '.$code.'). Pastikan akses web app: "Siapa saja".'];
  if (empty($j['ok'])) return [false, (string)($j['error'] ?? 'Ditolak Apps Script')];
  return [true, 'OK'];
}
function sheet_log(bool $ok, string $msg): void { setSetting('sheet_last', ['ts'=>time()*1000, 'ok'=>$ok, 'msg'=>mb_substr($msg, 0, 200)]); }
function sheet_queue(array $o): void { global $SHEETQ; static $reg = false; $SHEETQ[$o['no']] = $o; if (!$reg) { $reg = true; register_shutdown_function('sheet_flush'); } }
function sheet_flush(): void {
  global $SHEETQ; if (!$SHEETQ) return; $q = array_values($SHEETQ); $SHEETQ = [];
  try { $c = sheet_cfg(); if (!$c) return; if (function_exists('fastcgi_finish_request')) @fastcgi_finish_request(); elseif (function_exists('litespeed_finish_request')) @litespeed_finish_request();
    [$ok, $m] = sheet_post($c, ['action'=>'upsert', 'rows'=>array_map('sheet_row', $q)]); sheet_log($ok, $ok ? count($q).' baris terkirim' : $m); } catch (Throwable $e) { }
}

$a = $_GET['a'] ?? '';
switch ($a) {
case 'config':
  out(['tiers'=>tiers(), 'tlabels'=>$GLOBALS['TLAB'], 'qris'=>(bool)setting('qris'), 'qv'=>(int)setting('qv', 0), 'infaqMin'=>INFAQ_MIN]);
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
    $layanan = (string)($d['layanan'] ?? ''); $q = quote($layanan, tier_of($prov, $kota), $kg); if (!$q) fail('Pilih layanan pengiriman yang tersedia untuk tujuan ini');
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
  $tunai = !$k && ($d['bayarVia'] ?? '') === 'tunai';
  $base = $infaq + $ong - $dis; $total = $tunai ? $base : (int)(ceil($base/1000)*1000) + $kode; if ($tunai) $kode = 0; $now = time();
  $o = ['no'=>'KAL27-'.str_pad((string)($max+1), 4, '0', STR_PAD_LEFT), 'ts'=>$now*1000, 'nama'=>$nama, 'wa'=>$wa, 'email'=>$email, 'sebagai'=>$sebagai, 'metode'=>$metode, 'penerima'=>$penerima, 'hp'=>$hp,
    'prov'=>$prov, 'kota'=>$kota, 'kec'=>$kec, 'alamat'=>$alamat, 'pos'=>$pos, 'catatan'=>t($d['catatan'] ?? '', 300), 'qty'=>$qty, 'kg'=>$kg, 'kurir'=>$k ? 'jnt' : '', 'layanan'=>$layanan, 'etd'=>$etd, 'pdate'=>$pdate, 'pslot'=>$pslot,
    'ongkir'=>$ong, 'diskon'=>$dis, 'infaq'=>$infaq, 'base'=>$base, 'kode'=>$kode, 'total'=>$total, 'exp'=>$tunai ? (((new DateTime($pdate.' 23:59:59'))->getTimestamp() + 2*86400) * 1000) : ($now+EXP_H*3600)*1000, 'via'=>$tunai ? 'Tunai' : 'QRIS', 'buktiFile'=>'', 'buktiAt'=>0, 'tolak'=>'', 'paidAt'=>0, 'status'=>'Menunggu bayar', 'bayar'=>'Belum', 'resi'=>'', 'note'=>''];
  put_order($o); $p->exec('COMMIT'); out(pub($o));
case 'cek':
  limit('cek', 60); $d = body(); expire(); $o = load_order(strtoupper(t($d['no'] ?? '', 20)));
  if (!$o || w4($o['wa']) !== w4((string)($d['w4'] ?? '')) || strlen(w4((string)($d['w4'] ?? ''))) < 4) fail('Pesanan tidak ditemukan. Periksa nomor pesanan dan 4 digit akhir WhatsApp.', 404);
  out(pub($o));
case 'proof':
  limit('proof', 20); $d = body(); $o = load_order(strtoupper(t($d['no'] ?? '', 20)));
  if ($o && ($o['via'] ?? '') === 'Tunai') fail('Pesanan ini dibayar tunai saat pengambilan, tidak perlu bukti transfer');
  if (!$o || w4($o['wa']) !== w4((string)($d['w4'] ?? ''))) fail('Pesanan tidak ditemukan', 404);
  if (!in_array($o['status'], ['Menunggu bayar','Menunggu verifikasi'], true)) fail('Pesanan ini tidak bisa menerima bukti lagi');
  [$bin, $ext] = image_from_dataurl((string)($d['img'] ?? ''));
  $h = sha1($bin); $dup = db()->prepare("SELECT COUNT(*) FROM orders WHERE data LIKE ? AND no<>?"); $dup->execute(['%"buktiHash":"'.$h.'"%', $o['no']]);
  $nums = []; foreach ((array)($d['nums'] ?? []) as $n) { if (is_numeric($n) && count($nums) < 40) $nums[] = (int)$n; }
  $o['buktiFile'] = save_img($o['no'], $bin, $ext); $o['buktiHash'] = $h; $o['buktiAt'] = time()*1000; $o['tolak'] = '';
  $match = in_array((int)$o['total'], $nums, true) && $o['status'] === 'Menunggu bayar' && ($o['exp'] ?? PHP_INT_MAX) > time()*1000 && !(int)$dup->fetchColumn();
  $o['auto'] = ['ok'=>$match, 'dup'=>(bool)(int)$dup->fetchColumn(), 'read'=>count($nums) > 0];
  if ($match) { $o['status'] = 'Dibayar'; $o['bayar'] = 'Lunas'; $o['paidAt'] = time()*1000; } else $o['status'] = 'Menunggu verifikasi';
  put_order($o); out(pub($o));
case 'infaq':
  limit('infaq', 15); $d = body(); $nama = t($d['nama'] ?? '', 80); if (mb_strlen($nama) < 2) fail('Nama wajib diisi');
  [$bin, $ext] = image_from_dataurl((string)($d['img'] ?? ''));
  $p = db(); $max = 0; foreach ($p->query("SELECT id FROM infaq")->fetchAll(PDO::FETCH_COLUMN) as $id) $max = max($max, (int)substr($id, 4));
  $id = 'INF-'.str_pad((string)($max+1), 4, '0', STR_PAD_LEFT);
  $row = ['id'=>$id, 'ts'=>time()*1000, 'nama'=>$nama, 'sebagai'=>(in_array($d['sebagai'] ?? '', ['Umum / Jama’ah','Wali santri','Alumni','Lembaga / instansi','Lainnya'], true) ? $d['sebagai'] : 'Umum / Jama’ah'), 'file'=>save_img($id, $bin, $ext), 'dicatat'=>false, 'nominal'=>max(0, min(99999999, (int)($d['nominal'] ?? 0)))];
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
  foreach (['resi'=>60, 'note'=>500, 'tolak'=>300, 'batal'=>300] as $f => $n) if (isset($d[$f])) $o[$f] = t($d[$f], $n);
  if (isset($d['paidAt'])) $o['paidAt'] = (int)$d['paidAt'];
  if (isset($d['exp'])) $o['exp'] = (int)$d['exp'];
  put_order($o); out(adm($o));
case 'proofimg': admin_only(); $o = load_order((string)($_GET['no'] ?? '')); if (!$o || empty($o['buktiFile'])) { http_response_code(404); exit; } send_img($o['buktiFile']);
case 'infaq_list': admin_only(); $r = db()->query("SELECT data FROM infaq ORDER BY ts DESC")->fetchAll(PDO::FETCH_COLUMN); out(array_map(function($j){ $x = json_decode($j, true); $x['bukti'] = 'api.php?a=infproof&id='.rawurlencode($x['id']); unset($x['file']); return $x; }, $r));
case 'infproof': admin_only(); $s = db()->prepare("SELECT data FROM infaq WHERE id=?"); $s->execute([(string)($_GET['id'] ?? '')]); $j = $s->fetchColumn(); if (!$j) { http_response_code(404); exit; } send_img(json_decode($j, true)['file']);
case 'infaq_mark': admin_only(); $d = body(); $s = db()->prepare("SELECT data FROM infaq WHERE id=?"); $s->execute([(string)($d['id'] ?? '')]); $j = $s->fetchColumn(); if (!$j) fail('Tidak ditemukan', 404); $x = json_decode($j, true); if (isset($d['dicatat'])) $x['dicatat'] = !empty($d['dicatat']); if (isset($d['nominal'])) { $x['nominal'] = max(0, min(99999999, (int)$d['nominal'])); $x['nomEdit'] = true; } db()->prepare("UPDATE infaq SET data=? WHERE id=?")->execute([json_encode($x), $x['id']]); out(['ok'=>true]);
case 'infaq_link':
  admin_only(); $d = body(); $s = db()->prepare("SELECT data FROM infaq WHERE id=?"); $s->execute([(string)($d['id'] ?? '')]); $j = $s->fetchColumn(); if (!$j) fail('Konfirmasi infaq tidak ditemukan', 404); $x = json_decode($j, true);
  if (!empty($x['link'])) fail('Bukti ini sudah dihubungkan ke pesanan '.$x['link']);
  $o = load_order(strtoupper(t($d['no'] ?? '', 20))); if (!$o) fail('Pesanan tidak ditemukan', 404);
  if (($o['via'] ?? '') === 'Tunai') fail('Pesanan ini dibayar tunai, tidak butuh bukti transfer');
  if (!in_array($o['status'], ['Menunggu bayar','Menunggu verifikasi'], true)) fail('Pesanan ini sudah tidak menunggu pembayaran');
  $src = $DATA.'/proofs/'.basename((string)$x['file']); $bin = @file_get_contents($src); if ($bin === false) fail('File bukti tidak ditemukan', 500);
  $nom = (int)($x['nominal'] ?? 0);
  $o['buktiFile'] = save_img($o['no'], $bin, pathinfo($src, PATHINFO_EXTENSION)); $o['buktiHash'] = sha1($bin); $o['buktiAt'] = time()*1000; $o['tolak'] = '';
  $o['auto'] = ['ok'=>false, 'dup'=>false, 'read'=>$nom > 0, 'nominal'=>$nom, 'cocok'=>$nom > 0 && $nom === (int)$o['total'], 'src'=>'dipindahkan dari konfirmasi infaq '.$x['id']];
  $o['status'] = 'Menunggu verifikasi'; put_order($o);
  $x['link'] = $o['no']; $x['linkAt'] = time()*1000; $x['dicatat'] = true;
  db()->prepare("UPDATE infaq SET data=? WHERE id=?")->execute([json_encode($x), $x['id']]); out(['ok'=>true, 'no'=>$o['no'], 'cocok'=>$o['auto']['cocok']]);
case 'chpw':
  admin_only(); limit('chpw', 10); $d = body(); $c = @json_decode((string)@file_get_contents($DATA.'/admin.json'), true); $n = (string)($d['new'] ?? '');
  if (!$c || !password_verify((string)($d['old'] ?? ''), $c['hash'] ?? '')) { usleep(400000); fail('Kata sandi lama salah', 403); }
  if (strlen($n) < 8) fail('Kata sandi baru minimal 8 karakter');
  if (file_put_contents($DATA.'/admin.json', json_encode(['hash'=>password_hash($n, PASSWORD_DEFAULT)]), LOCK_EX) === false) fail('Gagal menyimpan', 500);
  out(['ok'=>true]);
case 'save_settings':
  admin_only(); $d = body();
  $t = $d['tiers'] ?? null; if (is_array($t) && count($t) === 14) { $tt = [0]; foreach ($t as $v) { $v = (int)$v; if ($v < 1000 || $v > 500000) fail('Tarif tidak wajar'); $tt[] = $v; } setSetting('tiers', $tt); }
  if (!empty($d['qrisImg'])) { [$bin, $ext] = image_from_dataurl((string)$d['qrisImg'], 4000000); setSetting('qris', save_img('qris', $bin, $ext)); setSetting('qv', time()); }
  out(['ok'=>true, 'tiers'=>tiers(), 'tlabels'=>$GLOBALS['TLAB'], 'qris'=>(bool)setting('qris'), 'qv'=>(int)setting('qv', 0)]);
case 'sheet_get':
  admin_only(); $c = setting('sheet'); out(['url'=>$c['url'] ?? '', 'hasToken'=>!empty($c['token']), 'last'=>setting('sheet_last')]);
case 'sheet_save':
  admin_only(); limit('sheet', 30); $d = body(); $u = trim((string)($d['url'] ?? '')); $tk = trim((string)($d['token'] ?? '')); $old = setting('sheet') ?: [];
  if ($u === '') { setSetting('sheet', []); out(['ok'=>true, 'off'=>true]); }
  if (!preg_match('#^https://script\.google\.com/macros/s/[A-Za-z0-9_-]+/exec$#', $u)) fail('Alamat harus berupa URL web app Apps Script (https://script.google.com/macros/s/…/exec)');
  if ($tk === '') $tk = (string)($old['token'] ?? ''); if (strlen($tk) < 8 || strlen($tk) > 100) fail('Token minimal 8 karakter');
  $c = ['url'=>$u, 'token'=>$tk]; [$ok, $m] = sheet_post($c, ['action'=>'ping']); if (!$ok) fail('Tes koneksi gagal: '.$m);
  setSetting('sheet', $c); sheet_log(true, 'Terhubung (tes berhasil)'); out(['ok'=>true]);
case 'sheet_sync':
  admin_only(); limit('sheetsync', 20); $c = sheet_cfg(); if (!$c) fail('Hubungkan Google Sheets dulu');
  $all = db()->query("SELECT data FROM orders ORDER BY ts ASC")->fetchAll(PDO::FETCH_COLUMN); $n = 0;
  foreach (array_chunk($all, 150) as $ch) { $rows = array_map(fn($j) => sheet_row(json_decode($j, true)), $ch); [$ok, $m] = sheet_post($c, ['action'=>'upsert', 'rows'=>$rows]); if (!$ok) { sheet_log(false, $m); fail('Sinkron gagal: '.$m); } $n += count($rows); }
  sheet_log(true, $n.' pesanan disinkronkan'); out(['ok'=>true, 'n'=>$n]);
default: fail('Tidak dikenal', 404);
}
