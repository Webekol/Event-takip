<?php
	include 'genel/header.php' ;
	require 'genel/status.php';
	require 'inc/_global/config.php'; 
	$one->l_m_content = 'boxed';

	if (yetkikontrol()!="yetkili") {
		header("location:index.php?durum=izinsiz");
		exit;
	};
// $db = PDO (ERRMODE_EXCEPTION), $id1 = aktif kul_id
header('X-Content-Type-Options: nosniff');
header('Content-Type: text/html; charset=utf-8');

// ------- Helpers -------
function sector_label($raw) {
  $s = mb_strtolower(trim((string)$raw), 'UTF-8');
  $s = preg_replace('/[_&]+/u', ' ', $s);
  $s = str_replace(['i̇','İ'], 'i', $s); // i dotted fix
  if ($s === '') return '';
  if (preg_match('/gida|gıda/u',$s)) return 'Gıda';
  if (preg_match('/icecek|içecek/u',$s)) return 'Gıda';
  if (preg_match('/kozmetik/u',$s)) return 'Kozmetik';
  if (preg_match('/moda|tekstil|giyim/u',$s)) return 'Moda';
  if (preg_match('/teknoloji|elektronik/u',$s)) return 'Teknoloji';
  if (preg_match('/hizmet|servis/u',$s)) return 'Hizmet';
  return mb_convert_case(mb_substr($s,0,1,'UTF-8'), MB_CASE_UPPER, 'UTF-8') . mb_substr($s,1,null,'UTF-8');
}
function normalize_phone($raw) {
  $raw = trim((string)$raw);
  if ($raw==='') return '';
  $raw = preg_replace('/^(?:p|tel|phone)\s*:\s*/i','',$raw);
  if (preg_match('/\+[\d\s().-]+/', $raw, $m)) {
    $d = preg_replace('/\D+/','',$m[0]); return $d?('+'.$d):'';
  }
  $d = preg_replace('/\D+/','',$raw);
  if ($d==='') return '';
  if (strpos($d,'00')===0) return '+'.substr($d,2);
  return $d;
}
function sanitize_text($s){
  if (class_exists('Normalizer')) $s = Normalizer::normalize((string)$s, Normalizer::FORM_KC);
  $s = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u','', $s);
  $s = preg_replace('/\p{Mn}+/u','',$s);
  $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u','',$s);
  $s = preg_replace('/\s+/u',' ',trim($s));
  return $s;
}
function json_ok($data=[]){ echo json_encode(['ok'=>true]+$data); exit; }
function json_err($msg){ http_response_code(400); echo json_encode(['ok'=>false,'error'=>$msg]); exit; }

// ------- AJAX Endpoints -------
if (isset($_GET['api'])) {
  header('Content-Type: application/json; charset=utf-8');

  // Güvenlik: sadece yetkili olsun
  if (!isset($db) || !isset($id1)) json_err('Auth');

  $api = $_GET['api'];

if ($api==='list') {
  // filters: owner, q, event, sektor
  $owner  = trim($_GET['owner'] ?? 'me'); // me | all | <kul_id int>
  $q      = trim($_GET['q'] ?? '');
  $fEvent = trim($_GET['event'] ?? '');
  $fSektor= trim($_GET['sektor'] ?? '');

  $params = [];

  $sqlBase = "FROM k_esnaf_takip_import t
              LEFT JOIN kullanicilar u_upd  ON u_upd.kul_id  = t.durum_by_id
              LEFT JOIN kullanicilar u_note ON u_note.kul_id = t.note_by_id";
  $where = " WHERE 1=1 ";

  // owner filtresi
  if ($owner === 'me') {
    $where .= " AND t.kul_id = :kul "; $params[':kul'] = $id1;
  } elseif ($owner === 'all') {
    // filtre yok
  } elseif (ctype_digit($owner)) {
    $where .= " AND t.kul_id = :own "; $params[':own'] = (int)$owner;
  } else {
    $where .= " AND t.kul_id = :kul "; $params[':kul'] = $id1;
  }

  // arama filtreleri
  if ($q!=='')      { $where.=" AND (t.isim LIKE :q OR t.email LIKE :q OR t.telefon LIKE :q OR t.company_name LIKE :q)"; $params[':q']="%$q%"; }
  if ($fEvent!=='') { $where.=" AND t.`event` = :ev"; $params[':ev']=$fEvent; }
  if ($fSektor!==''){ $where.=" AND t.sektor = :sx"; $params[':sx']=$fSektor; }

  // ana liste — NOTE alanları ve isimler dahil
  $sql = "SELECT t.id, t.isim, t.telefon, t.email, t.sektor, t.company_name, t.`event`,
                 t.note, t.note_by_id, t.note_updated_at,
                 t.bas_vur_dur, t.durum, t.created_at,
                 t.durum_by_id, t.durum_updated_at,
                 u_upd.kul_kisi  AS durum_by_name,
                 u_note.kul_kisi AS note_by_name
          $sqlBase $where
          ORDER BY t.id DESC
          LIMIT 500";
  $st = $db->prepare($sql); $st->execute($params);
  $rows = $st->fetchAll(PDO::FETCH_ASSOC);

  // event & sektör listeleri (owner filtresiyle)
  $ev = $db->prepare("SELECT DISTINCT t.`event` $sqlBase $where AND t.`event` IS NOT NULL AND t.`event`<>'' ORDER BY t.`event`");
  $ev->execute($params);
  $events = array_column($ev->fetchAll(PDO::FETCH_ASSOC),'event');

  $sx = $db->prepare("SELECT DISTINCT t.sektor $sqlBase $where AND t.sektor IS NOT NULL AND t.sektor<>'' ORDER BY t.sektor");
  $sx->execute($params);
  $sektors = array_column($sx->fetchAll(PDO::FETCH_ASSOC),'sektor');

  // owner listesi (genel)
  $owners = $db->query("SELECT t.kul_id AS id,
                               COALESCE(u.kul_kisi, CONCAT('user#',t.kul_id)) AS ad,
                               COUNT(*) AS cnt
                        FROM k_esnaf_takip_import t
                        LEFT JOIN kullanicilar u ON u.kul_id=t.kul_id
                        GROUP BY t.kul_id
                        ORDER BY cnt DESC")->fetchAll(PDO::FETCH_ASSOC);

  json_ok(['rows'=>$rows,'events'=>$events,'sektors'=>$sektors,'owners'=>$owners]);
}


  if ($api==='add') {
    $isim = sanitize_text($_POST['isim'] ?? '');
    $telefon_norm = normalize_phone($_POST['telefon'] ?? '');
    $telefon = $telefon_norm;
    $email = trim($_POST['email'] ?? '');
    $email_norm = mb_strtolower($email, 'UTF-8');
    $company = sanitize_text($_POST['company_name'] ?? '');
    $sektor = sanitize_text($_POST['sektor'] ?? '');
    $event  = sanitize_text($_POST['event'] ?? '');
    if ($isim==='' && $telefon==='' && $email==='') json_err('İsim/Telefon/Email en az biri gerekir');

    // dupe -> sayacı +1
    $dup = null;
    if ($telefon!=='') {
      $s=$db->prepare("SELECT id FROM k_esnaf_takip_import WHERE kul_id=:k AND telefon_norm=:t LIMIT 1");
      $s->execute([':k'=>$id1,':t'=>$telefon]); $dup=$s->fetch(PDO::FETCH_ASSOC);
    }
    if (!$dup && $telefon==='' && $email_norm!=='') {
      $s=$db->prepare("SELECT id FROM k_esnaf_takip_import WHERE kul_id=:k AND email_norm=:e LIMIT 1");
      $s->execute([':k'=>$id1,':e'=>$email_norm]); $dup=$s->fetch(PDO::FETCH_ASSOC);
    }
    if ($dup) {
      $u=$db->prepare("UPDATE k_esnaf_takip_import SET bas_vur_dur=bas_vur_dur+1, `event`=:ev, last_seen_at=NOW() WHERE id=:id");
      $u->execute([':ev'=>$event,':id'=>$dup['id']]);
      json_ok(['id'=>$dup['id'],'incremented'=>true]);
    }

    $ins=$db->prepare("INSERT INTO k_esnaf_takip_import
      (kul_id, isim, telefon, email, telefon_norm, email_norm, sektor, company_name, `event`, source_file, created_at, bas_vur_dur, last_seen_at, durum)
      VALUES (:k,:isim,:tel,:mail,:t_norm,:e_norm,:sek,:cmp,:ev,'manual',NOW(),1,NOW(),0)");
    $ins->execute([':k'=>$id1,':isim'=>$isim,':tel'=>$telefon,':mail'=>$email,':t_norm'=>$telefon,':e_norm'=>$email_norm,':sek'=>$sektor,':cmp'=>$company,':ev'=>$event]);
    json_ok(['id'=>$db->lastInsertId(),'incremented'=>false]);
  }

if ($api==='status') {
  $id = (int)($_POST['id'] ?? 0);
  $durum = (int)($_POST['durum'] ?? 0); // 0..4
  // Son işlemi yapan: mevcut giriş yapan kullanıcı ($id1)
  $u=$db->prepare("UPDATE k_esnaf_takip_import 
                   SET durum=:d, durum_by_id=:by, durum_updated_at=NOW()
                   WHERE id=:id AND kul_id=:k");
  $u->execute([':d'=>$durum,':by'=>$id1,':id'=>$id,':k'=>$id1]);
  json_ok();
}


if ($api==='note_get') {
  $id = (int)($_GET['id'] ?? 0);
  $st = $db->prepare("SELECT note, note_by_id, note_updated_at FROM k_esnaf_takip_import WHERE id=:id");
  $st->execute([':id'=>$id]);
  $row = $st->fetch(PDO::FETCH_ASSOC);
  json_ok(['note'=>$row['note'] ?? '', 'by'=>$row['note_by_id'] ?? null, 'at'=>$row['note_updated_at'] ?? null]);
}

if ($api==='note_set') {
  $id = (int)($_POST['id'] ?? 0);
  $note = (string)($_POST['note'] ?? '');
  // Kaydeden kişi: aktif kullanıcı
  $u = $db->prepare("UPDATE k_esnaf_takip_import
                     SET note=:n, note_by_id=:by, note_updated_at=NOW()
                     WHERE id=:id");
  $u->execute([':n'=>$note, ':by'=>$id1, ':id'=>$id]);
  json_ok();
}


  if ($api==='transfer') {
    // mode: 'selected' or 'by_event', target: user id, ids[] or event
    $mode = $_POST['mode'] ?? 'selected';
    $target = (int)($_POST['target'] ?? 0);
    $ids = $_POST['ids'] ?? [];
    $event = $_POST['event'] ?? '';
    $copy = (int)($_POST['copy'] ?? 0); // 0: move, 1: copy

    if ($target<=0) json_err('Hedef kullanıcı ID');
    if ($mode==='selected') {
      if (!is_array($ids) || !count($ids)) json_err('Seçim yok');
      $ids = array_map('intval',$ids);
      if ($copy) {
        // duplicate to target
        $in = implode(',', array_fill(0,count($ids),'?'));
        $st = $db->prepare("SELECT * FROM k_esnaf_takip_import WHERE kul_id=? AND id IN ($in)");
        $st->execute(array_merge([$id1],$ids));
        $rows=$st->fetchAll(PDO::FETCH_ASSOC);
        $ins=$db->prepare("INSERT INTO k_esnaf_takip_import (kul_id, isim, telefon, email, telefon_norm, email_norm, sektor, company_name, `event`, source_file, created_at, bas_vur_dur, last_seen_at, durum)
                           VALUES (:k,:isim,:tel,:mail,:t_norm,:e_norm,:sek,:cmp,:ev,:src,:cr,:bs,:ls,:dr)");
        foreach($rows as $r){
          $ins->execute([
            ':k'=>$target, ':isim'=>$r['isim'], ':tel'=>$r['telefon'], ':mail'=>$r['email'],
            ':t_norm'=>$r['telefon_norm'], ':e_norm'=>$r['email_norm'], ':sek'=>$r['sektor'],
            ':cmp'=>$r['company_name'], ':ev'=>$r['event'], ':src'=>'transfer-copy', ':cr'=>$r['created_at'],
            ':bs'=>$r['bas_vur_dur'], ':ls'=>date('Y-m-d H:i:s'), ':dr'=>$r['durum'] ?? 0
          ]);
        }
      } else {
        $in = implode(',', array_fill(0,count($ids),'?'));
        $st = $db->prepare("UPDATE k_esnaf_takip_import SET kul_id=? WHERE kul_id=? AND id IN ($in)");
        $st->execute(array_merge([$target,$id1],$ids));
      }
      json_ok(['count'=>count($ids)]);
    } else {
      // by_event
      $event = sanitize_text($event);
      if ($event==='') json_err('Event boş');
      if ($copy) {
        $st=$db->prepare("SELECT * FROM k_esnaf_takip_import WHERE kul_id=:k AND `event`=:e");
        $st->execute([':k'=>$id1, ':e'=>$event]);
        $rows=$st->fetchAll(PDO::FETCH_ASSOC);
        $ins=$db->prepare("INSERT INTO k_esnaf_takip_import (kul_id, isim, telefon, email, telefon_norm, email_norm, sektor, company_name, `event`, source_file, created_at, bas_vur_dur, last_seen_at, durum)
                           VALUES (:k,:isim,:tel,:mail,:t_norm,:e_norm,:sek,:cmp,:ev,:src,:cr,:bs,:ls,:dr)");
        foreach($rows as $r){
          $ins->execute([
            ':k'=>$target, ':isim'=>$r['isim'], ':tel'=>$r['telefon'], ':mail'=>$r['email'],
            ':t_norm'=>$r['telefon_norm'], ':e_norm'=>$r['email_norm'], ':sek'=>$r['sektor'],
            ':cmp'=>$r['company_name'], ':ev'=>$r['event'], ':src'=>'transfer-copy-event', ':cr'=>$r['created_at'],
            ':bs'=>$r['bas_vur_dur'], ':ls'=>date('Y-m-d H:i:s'), ':dr'=>$r['durum'] ?? 0
          ]);
        }
        json_ok(['count'=>count($rows)]);
      } else {
        $st=$db->prepare("UPDATE k_esnaf_takip_import SET kul_id=:t WHERE kul_id=:k AND `event`=:e");
        $st->execute([':t'=>$target, ':k'=>$id1, ':e'=>$event]);
        json_ok(['moved'=>$st->rowCount()]);
      }
    }
  }

  if ($api==='mail_templates') {
    $rows = $db->query("SELECT id, title, subject FROM k_mail_templates ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    json_ok(['rows'=>$rows]);
  }
  if ($api==='mail_template_get') {
    $id = (int)($_GET['id'] ?? 0);
    $st=$db->prepare("SELECT id, title, subject, body FROM k_mail_templates WHERE id=:i");
    $st->execute([':i'=>$id]);
    json_ok(['tpl'=>$st->fetch(PDO::FETCH_ASSOC)]);
  }
  if ($api==='send_email') {
    // alıcı bilgileri ve şablon gövdesi gelir
    $to = trim($_POST['to'] ?? '');
    $subject = trim($_POST['subject'] ?? '');
    $body = (string)($_POST['body'] ?? '');
    if ($to==='' || !filter_var($to, FILTER_VALIDATE_EMAIL)) json_err('Alıcı email geçersiz');
    // Basit PHP mail(); projede SMTP varsa oraya entegre et.
    $headers = "MIME-Version: 1.0\r\nContent-type:text/html; charset=UTF-8\r\n";
    $ok = @mail($to, '=?UTF-8?B?'.base64_encode($subject).'?=', $body, $headers);
    if (!$ok) json_err('Mail gönderilemedi (mail() yapılandırması).');
    json_ok();
  }
  if ($api==='wa_templates') {
    $rows = $db->query("SELECT id, title FROM k_whatsapp_templates ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
    json_ok(['rows'=>$rows]);
  }
  if ($api==='wa_template_get') {
    $id = (int)($_GET['id'] ?? 0);
    $st=$db->prepare("SELECT id, title, body FROM k_whatsapp_templates WHERE id=:i");
    $st->execute([':i'=>$id]);
    json_ok(['tpl'=>$st->fetch(PDO::FETCH_ASSOC)]);
  }

  json_err('Unknown');
}

// ------- Page (UI) -------
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title>Takip — Yönetim</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
/* === Açık Tema (beyaz ağırlıklı) === */
body {
  font-family: system-ui, -apple-system, Segoe UI, Roboto, Ubuntu, Arial, sans-serif;
  margin: 0;
  background: #f9fafb;
  color: #222;
}
.wrap {
  max-width: 1200px;
  margin: 32px auto;
  padding: 0 16px;
}
h1 {
  font-size: 22px;
  margin: 0 0 20px;
  color: #111;
}
.card {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 16px 20px;
  margin-bottom: 16px;
  box-shadow: 0 2px 6px rgba(0,0,0,0.04);
}
.row {
  display: flex;
  gap: 12px;
  flex-wrap: wrap;
}
.input, select, textarea {
  background: #fff;
  border: 1px solid #d1d5db;
  border-radius: 8px;
  color: #111;
  padding: 10px 12px;
}
.input:focus, select:focus, textarea:focus {
  outline: none;
  border-color: #2563eb;
  box-shadow: 0 0 0 2px rgba(37,99,235,0.15);
}
.btn {
  background: #2563eb;
  border: none;
  border-radius: 8px;
  color: #fff;
  padding: 10px 16px;
  cursor: pointer;
  transition: background .2s ease;
}
.btn:hover {
  background: #1d4ed8;
}
.btn:disabled {
  opacity: .6;
  cursor: not-allowed;
}
.table {
  width: 100%;
  border-collapse: collapse;
}
.table th, .table td {
  border-bottom: 1px solid #e5e7eb;
  padding: 10px 8px;
  text-align: left;
  vertical-align: middle;
}
.table thead {
  background: #f3f4f6;
  color: #111;
}
.badge {
  display: inline-block;
  padding: 3px 8px;
  border-radius: 8px;
  font-size: 12px;
  background: #f3f4f6;
  color: #111;
  border: 1px solid #e5e7eb;
}
.status {
  display: inline-block;
  padding: 4px 8px;
  border-radius: 8px;
  font-weight: 600;
}
.st0 { background:#fff; color:#111; border:1px solid #d1d5db; } /* Beklemede */
.st1 { background:#fde68a; color:#111; } /* Görüşmede */
.st2 { background:#22c55e; color:#fff; } /* Katılacak form gitti */
.st3 { background:#ef4444; color:#fff; } /* İstemiyor */
.st4 { background:#9ca3af; color:#fff; } /* Gereksiz */
.actions, .icons {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
  align-items: center;
}
.iconbtn {
  width: 32px;
  height: 32px;
  border-radius: 8px;
  background: #f3f4f6;
  border: 1px solid #e5e7eb;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  cursor: pointer;
  transition: all .2s ease;
}
.iconbtn:hover {
  background: #e0e7ff;
  border-color: #c7d2fe;
}
.iconbtn svg {
  width: 18px;
  height: 18px;
  fill: #374151;
}
.cell-company small {
  display: block;
  color: #6b7280;
  font-size: 12px;
  margin-top: 2px;
}
.view-pill {
  display: inline-flex;
  gap: 6px;
  align-items: center;
  padding: 6px 10px;
  border-radius: 10px;
  background: #f9fafb;
  border: 1px solid #e5e7eb;
  cursor: pointer;
  transition: background .2s ease;
}
.view-pill:hover {
  background: #e0e7ff;
  border-color: #c7d2fe;
}
.kucuk {
  font-size: 12px;
  color: #6b7280;
}
.modal-back {
  position: fixed;
  inset: 0;
  background: rgba(0,0,0,.4);
  display: none;
  align-items: center;
  justify-content: center;
  z-index: 1000;
}
.modal {
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  padding: 20px;
  max-width: 560px;
  width: 95%;
  color: #111;
  box-shadow: 0 4px 20px rgba(0,0,0,0.1);
}

.modal h3 {
  margin-top: 0;
  font-size: 18px;
}
.close {
  float: right;
  cursor: pointer;
  color: #9ca3af;
}
.close:hover {
  color: #111;
}
hr {
  border: 0;
  border-top: 1px solid #e5e7eb;
  margin: 12px 0;
}
th.chk, td.chk {
  width: 36px;
}
/* select (durum) renkleri */
.stsel.st0{ background:#fff;      color:#111; border-color:#d1d5db; }
.stsel.st1{ background:#fde68a;   color:#111; }
.stsel.st2{ background:#22c55e;   color:#fff; }
.stsel.st3{ background:#ef4444;   color:#fff; }
.stsel.st4{ background:#9ca3af;   color:#fff; }

/* native select'te ok işaretinin arkası da renklensin */
.stsel{ transition: background .15s ease, color .15s ease, border-color .15s ease; }

.note-pill {
  display:inline-block; margin-top:6px; font-size:12px; color:#6b7280; cursor:pointer;
}
.note-pill:hover { text-decoration: underline; color:#2563eb; }


</style>
</head>
<body>
<div class="wrap">
  <h1>Kayıt Yönetimi</h1>

  <!-- Ekle -->
  <div class="card">
    <h3>Yeni Kişi Ekle</h3>
    <div class="row">
      <input class="input" id="f_isim" placeholder="İsim">
      <input class="input" id="f_tel" placeholder="Telefon">
      <input class="input" id="f_mail" placeholder="E-posta">
      <input class="input" id="f_cmp" placeholder="Firma">
      <input class="input" id="f_sek" placeholder="Sektör (ör. gıda_&_içecek)">
      <input class="input" id="f_evt" placeholder="Event">
      <button class="btn" id="btn_add">Ekle</button>
    </div>
    <div id="add_note" class="kucuk"></div>
  </div>

  <!-- Filtreler ve toplu aksiyon -->
  <div class="card">
    <div class="row">
      <input class="input" id="q" placeholder="Ara: isim/email/telefon/firma" style="flex:1">
	  <select id="f_owner" class="input">
  <option value="me" selected>Benim</option>
  <option value="all">Tümü</option>
</select>

      <select id="f_event" class="input"><option value="">Event (tümü)</option></select>
      <select id="f_sektor" class="input"><option value="">Sektör (tümü)</option></select>
	  <select id="f_durum" class="input">
  <option value="aktif" selected>Aktif (Beklemede + Görüşmede)</option>
  <option value="all">Tümü</option>
  <option value="0">Beklemede</option>
  <option value="1">Görüşmede</option>
  <option value="2">Katılacak form gitti</option>
  <option value="3">İstemiyor</option>
  <option value="4">Gereksiz</option>
</select>

      <button class="btn" id="btn_reload">Yenile</button>
    </div>
    <div class="row" style="margin-top:8px">
      <button class="btn" id="btn_transfer_sel">Seçilileri Aktar</button>
      <button class="btn" id="btn_transfer_event">Bu Event’i Aktar</button>
      <span class="kucuk">Aktarım: hedef kullanıcı seçimi pencereden yapılır. Kopyala (çoğalt) veya Taşı seçenekleri mevcut.</span>
    </div>
  </div>

  <!-- Tablo -->
  <div class="card" id="table_card">
    <table class="table" id="grid">
      <thead>
  <tr>
    <th class="chk"><input type="checkbox" id="chk_all"></th>
    <th>Sektör</th>
    <th>Firma / <span class="kucuk">İsim</span></th>
    <th>Telefon</th>
    <th>Event</th>
    <th>Durum</th>
    <th>Aksiyon</th>
    <th></th> <!-- Detay -->
  </tr>
</thead>

      <tbody></tbody>
    </table>
    <div class="kucuk" id="count_info"></div>
  </div>
</div>

<!-- Modal: Aktarım -->
<div class="modal-back" id="m_transfer">
  <div class="modal">
    <span class="close" onclick="hide('m_transfer')">✖</span>
    <h3>Aktarım</h3>
    <div>
     
    <label class="kucuk">Hedef Kullanıcı:</label>
<?php
  try{
    if (isset($db)) {
      // İstenilen tablo/alanlar: kullanicilar.kul_id = id, kullanicilar.kul_kisi = görünen ad
      $uu = $db->query("SELECT kul_id AS id, kul_kisi AS ad FROM kullanicilar WHERE kul_kisi IS NOT NULL AND kul_kisi<>'' ORDER BY kul_kisi ASC")->fetchAll(PDO::FETCH_ASSOC);
      echo '<select id="trg_user_sel" class="input" style="margin-top:6px"><option value="">Seç...</option>';
      foreach($uu as $u){
        echo '<option value="'.htmlspecialchars($u['id']).'">'.htmlspecialchars($u['ad'].' (#'.$u['id'].')').'</option>';
      }
      echo '</select>';
    }
  } catch(Throwable $e){}
?>

      <hr>
      <label><input type="checkbox" id="trg_copy"> Kopyala (çoğalt), taşıma yerine</label>
      <div class="row" style="margin-top:12px">
        <button class="btn" id="btn_do_transfer">Seçilileri Aktar</button>
        <button class="btn" id="btn_do_transfer_event">Bu Event’i Aktar</button>
      </div>
    </div>
  </div>
</div>

<!-- Modal: Mail -->
<div class="modal-back" id="m_mail">
  <div class="modal">
    <span class="close" onclick="hide('m_mail')">✖</span>
    <h3>E-posta Gönder</h3>
    <div class="kucuk" id="mail_to"></div>
    <div class="row" style="margin-top:8px">
      <select class="input" id="mail_tpl"><option value="">Şablon seç…</option></select>
      <button class="btn" id="mail_load">Yükle</button>
    </div>
    <input class="input" id="mail_subj" placeholder="Konu" style="width:100%;margin-top:8px">
    <textarea class="input" id="mail_body" style="width:100%;height:180px;margin-top:8px" placeholder="İçerik ({{isim}}, {{company}}, {{event}}, {{telefon}}, {{email}})"></textarea>
    <div class="row" style="margin-top:8px"><button class="btn" id="mail_send">Gönder</button></div>
  </div>
</div>

<!-- Modal: WhatsApp -->
<div class="modal-back" id="m_wa">
  <div class="modal">
    <span class="close" onclick="hide('m_wa')">✖</span>
    <h3>WhatsApp Mesajı</h3>
    <div class="kucuk" id="wa_to"></div>
    <div class="row" style="margin-top:8px">
      <select class="input" id="wa_tpl"><option value="">Şablon seç…</option></select>
      <button class="btn" id="wa_load">Yükle</button>
    </div>
    <textarea class="input" id="wa_body" style="width:100%;height:160px;margin-top:8px" placeholder="Mesaj ({{isim}}, {{company}}, {{event}}, {{telefon}}, {{email}})"></textarea>
    <div class="row" style="margin-top:8px"><button class="btn" id="wa_open">WhatsApp’ta Aç</button></div>
  </div>
</div>


<!-- Modal: Kayıt Detayı -->
<div class="modal-back" id="m_view">
  <div class="modal">
    <span class="close" onclick="hide('m_view')">✖</span>
    <h3>Kayıt Detayı</h3>
    <div id="v_wrap">
      <!-- SIRALAMA: Sektör, Firma (altında isim), Telefon, Event, Durum, Aksiyon (ikonlar) -->
      <div style="margin:8px 0">
        <div class="badge">Sektör</div>
        <div id="v_sektor" style="margin-top:6px"></div>
      </div>
      <div style="margin:8px 0">
        <div class="badge">Firma</div>
        <div id="v_company" style="margin-top:6px"></div>
        <small id="v_isim" style="color:#9aa0a6"></small>
      </div>
      <div style="margin:8px 0">
        <div class="badge">Telefon</div>
        <div id="v_tel" style="margin-top:6px"></div>
      </div>
      <div style="margin:8px 0">
        <div class="badge">Event</div>
        <div id="v_event" style="margin-top:6px"></div>
      </div>

      <div style="margin:12px 0">
        <div class="badge">Aksiyon</div>
        <div class="icons" style="margin-top:8px">
          <a class="iconbtn" id="v_email" title="E-posta">
            <!-- mail -->
            <svg viewBox="0 0 24 24"><path d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2ZM4 8l8 5 8-5"/></svg>
          </a>
          <a class="iconbtn" id="v_whatsapp" title="WhatsApp">
            <!-- wa -->
            <svg viewBox="0 0 24 24"><path d="M20.5 3.5A11 11 0 0 0 3 16.9L2 22l5.3-1a11 11 0 0 0 13.2-17.5ZM8.8 7.8c.2-.6.3-.7.7-.7h.6c.2 0 .4 0 .5.4s.6 1.3.6 1.4.1.2 0 .3-.1.3-.3.5-.3.4-.1.7a6.5 6.5 0 0 0 1.1 1.4c.7.6 1.3.8 1.6.9s.4 0 .6-.2l.5-.6c.2-.3.4-.2.7-.1l1.2.5c.3.1.7.3.7.6s.2.6.1 1-.7 1-1.4 1.1a4.1 4.1 0 0 1-1.8-.3c-.4-.2-1.1-.4-1.9-.9a8.8 8.8 0 0 1-3-3.1c-.3-.5-.7-1.3-.8-2s.1-1.3.3-1.6Z"/></svg>
          </a>
          <a class="iconbtn" id="v_transfer" title="Aktar">
            <!-- arrows -->
            <svg viewBox="0 0 24 24"><path d="M7 7h11l-3-3M17 17H6l3 3"/></svg>
          </a>
        </div>
      </div>
    </div>
  </div>
</div>
<!-- Modal: Not -->
<div class="modal-back" id="m_note">
  <div class="modal">
    <span class="close" onclick="hide('m_note')">✖</span>
    <h3>Kayıt Notu</h3>
    <div class="kucuk" id="note_meta" style="margin-top:-6px;color:#6b7280"></div>
    <textarea class="input" id="note_text" style="width:100%;height:180px;margin-top:10px" placeholder="Bu kayda ait not..."></textarea>
    <div class="row" style="margin-top:10px">
      <button class="btn" id="note_save">Kaydet</button>
    </div>
  </div>
</div>


<script>
/* ========= Helpers ========= */
const $  = s => document.querySelector(s);
const $$ = s => document.querySelectorAll(s);
function show(id){ $('#'+id).style.display='flex'; }
function hide(id){ $('#'+id).style.display='none'; }
function selIds(){ return [...$$('.rowchk:checked')].map(x=>parseInt(x.value)); }
function escapeHtml(s){ return (s??'').toString().replace(/[&<>"']/g, m=>({ '&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;' }[m])); }
function escapeAttr(s){ return escapeHtml(s).replace(/"/g,'&quot;'); }
function form(obj){ const f=new FormData(); Object.entries(obj).forEach(([k,v])=>{ if(Array.isArray(v)) v.forEach(x=>f.append(k+'[]',x)); else f.append(k,v);}); return f; }
function fillTemplates(){
  fetch('?api=mail_templates').then(r=>r.json()).then(j=>{
    if(j.ok){ const s=$('#mail_tpl'); if(s){ s.innerHTML='<option value="">Şablon seç…</option>';
      j.rows.forEach(t=>{ const o=document.createElement('option'); o.value=t.id; o.textContent=`#${t.id} ${t.title}`; s.appendChild(o); });
    }}
  });
  fetch('?api=wa_templates').then(r=>r.json()).then(j=>{
    if(j.ok){ const s=$('#wa_tpl'); if(s){ s.innerHTML='<option value="">Şablon seç…</option>';
      j.rows.forEach(t=>{ const o=document.createElement('option'); o.value=t.id; o.textContent=`#${t.id} ${t.title}`; s.appendChild(o); });
    }}
  });
}

/* ========= Data Load ========= */
function load(){
  const q  = $('#q')?.value.trim() ?? '';
  const ev = $('#f_event')?.value ?? '';
  const sx = $('#f_sektor')?.value ?? '';
  const df = $('#f_durum')?.value ?? 'aktif'; // aktif=0&1, all=tümü, 0..4 tek tek

const owner = $('#f_owner')?.value ?? 'me';
fetch(`?api=list&owner=${encodeURIComponent(owner)}&q=${encodeURIComponent(q)}&event=${encodeURIComponent(ev)}&sektor=${encodeURIComponent(sx)}`)
  .then(r=>r.json()).then(j=>{
    if(!j.ok) return;
    // OWNER dropdown doldur
    const owSel = $('#f_owner');
    if (owSel && j.owners) {
      const cur = owSel.value || 'me';
      owSel.innerHTML = '<option value="me">Benim</option><option value="all">Tümü</option>';
      j.owners.forEach(o=>{
        const opt = document.createElement('option');
        opt.value = o.id;
        opt.textContent = `${o.ad} (#${o.id}) — ${o.cnt}`;
        owSel.appendChild(opt);
      });
      // önceki seçim korunur
      if ([...owSel.options].some(x=>x.value===cur)) owSel.value = cur;
    }

    // Event/Sektör dropdownları doldur (mevcut kodun aynı mantığı)
    const evSel=$('#f_event'); if (evSel){ const curEv=evSel.value; evSel.innerHTML='<option value="">Event (tümü)</option>';
      j.events.forEach(e=>{ const o=document.createElement('option'); o.value=e; o.textContent=e; evSel.appendChild(o); });
      if (curEv) evSel.value=curEv;
    }
    const sxSel=$('#f_sektor'); if (sxSel){ const curSx=sxSel.value; sxSel.innerHTML='<option value="">Sektör (tümü)</option>';
      j.sektors.forEach(s=>{ const o=document.createElement('option'); o.value=s; o.textContent=s; sxSel.appendChild(o); });
      if (curSx) sxSel.value=curSx;
    }

    // ... (durum filtresi ve render çağrısı mevcut akış)


      // Durum filtresi
      let rows = j.rows;
      if (df === 'aktif') {
        rows = rows.filter(r => [0,1].includes(parseInt(r.durum||0)));
      } else if (df === 'all') {
        // hiç dokunma
      } else if (/^[0-4]$/.test(df)) {
        const d = parseInt(df);
        rows = rows.filter(r => parseInt(r.durum||0) === d);
      }

      render(rows);

      // Sayım bilgisi
      const info = $('#count_info');
      if (info){
        let label = 'Aktif (Beklemede + Görüşmede)';
        if (df==='all') label = 'Tümü';
        else if (/^[0-4]$/.test(df)) {
          const map = {0:'Beklemede',1:'Görüşmede',2:'Katılacak form gitti',3:'İstemiyor',4:'Gereksiz'};
          label = map[parseInt(df)];
        }
        info.textContent = `${rows.length} kayıt gösteriliyor — Durum: ${label}.`;
      }
    });
}

/* ========= Render ========= */
function render(rows){
	
  const tb=$('#grid tbody'); if (!tb) return; tb.innerHTML='';
  rows.forEach(r=>{
    // Sektör etiketi (gıda_&_içecek → Gıda)
    const sekLbl = (()=>{
      const s=(r.sektor||'').toLowerCase().replace(/[_&]+/g,' ');
      if(/gida|gıda/.test(s) || /icecek|içecek/.test(s)) return 'Gıda';
      if(/kozmetik/.test(s)) return 'Kozmetik';
      if(/moda|tekstil|giyim/.test(s)) return 'Moda';
      if(/teknoloji|elektronik/.test(s)) return 'Teknoloji';
      if(/hizmet|servis/.test(s)) return 'Hizmet';
      return s ? s.charAt(0).toUpperCase()+s.slice(1) : '';
    })();
    const st=parseInt(r.durum||0);
    const stText=['Beklemede','Görüşmede','Katılacak form gitti','İstemiyor','Gereksiz'][st]||'Beklemede';

    // SVG ikonlar
    const svgMail = `<svg viewBox="0 0 24 24"><path d="M20 4H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2ZM4 8l8 5 8-5"/></svg>`;
    const svgWA   = `<svg viewBox="0 0 24 24"><path d="M20.5 3.5A11 11 0 0 0 3 16.9L2 22l5.3-1a11 11 0 0 0 13.2-17.5ZM8.8 7.8c.2-.6.3-.7.7-.7h.6c.2 0 .4 0 .5.4s.6 1.3.6 1.4.1.2 0 .3-.1.3-.3.5-.3.4-.1.7a6.5 6.5 0 0 0 1.1 1.4c.7.6 1.3.8 1.6.9s.4 0 .6-.2l.5-.6c.2-.3.4-.2.7-.1l1.2.5c.3.1.7.3.7.6s.2.6.1 1-.7 1-1.4 1.1a4.1 4.1 0 0 1-1.8-.3c-.4-.2-1.1-.4-1.9-.9a8.8 8.8 0 0 1-3-3.1c-.3-.5-.7-1.3-.8-2s.1-1.3.3-1.6Z"/></svg>`;
    const svgMove = `<svg viewBox="0 0 24 24"><path d="M7 7h11l-3-3M17 17H6l3 3"/></svg>`;

    const tr=document.createElement('tr');
    tr.innerHTML = `
      <td class="chk"><input type="checkbox" class="rowchk" value="${r.id}"></td>

      <!-- Sektör + created_at -->
      <td>${escapeHtml(sekLbl)}${
        r.created_at ? `<small class="kucuk" style="display:block;margin-top:2px">${escapeHtml(r.created_at)}</small>` : ''
      }</td>

      <!-- Firma + alt satırda isim -->
      <td class="cell-company">${escapeHtml(r.company_name||'')}<small>${escapeHtml(r.isim||'')}</small></td>

      <!-- Telefon + alt satırda e-posta -->
      <td>${escapeHtml(r.telefon||'')}<small class="kucuk" style="display:block;margin-top:2px">${escapeHtml(r.email||'')}</small></td>

      <td>
  <span class="badge">${escapeHtml(r.event||'')}</span>
  <div class="note-pill"
       data-id="${r.id}"
       data-by="${escapeAttr(r.note_by_name||'')}"
       data-at="${escapeAttr(r.note_updated_at||'')}"
       data-note="${escapeAttr(r.note||'')}">
    ${ r.note && r.note.trim() !== '' ? escapeHtml((r.note||'').slice(0,40)) + (r.note.length>40?'…':'') : 'Not ekle' }
  </div>
</td>


<td>
  <select class="input stsel st${st}" data-id="${r.id}">
    <option value="0" ${st===0?'selected':''}>Beklemede</option>
    <option value="1" ${st===1?'selected':''}>Görüşmede</option>
    <option value="2" ${st===2?'selected':''}>Katılacak form gitti</option>
    <option value="3" ${st===3?'selected':''}>İstemiyor</option>
    <option value="4" ${st===4?'selected':''}>Gereksiz</option>
  </select>
  ${
    (r.durum_by_name || r.durum_updated_at)
      ? `<small class="kucuk" style="display:block;margin-top:4px;color:#6b7280">
           ${escapeHtml(r.durum_by_name || '—')}
           ${r.durum_updated_at ? ' • ' + escapeHtml(r.durum_updated_at) : ''}
         </small>`
      : ''
  }
</td>



      <td>
        <div class="icons">
          <a class="iconbtn i-mail" title="E-posta"
             data-mail="${escapeAttr(r.email||'')}"
             data-isim="${escapeAttr(r.isim||'')}"
             data-company="${escapeAttr(r.company_name||'')}"
             data-event="${escapeAttr(r.event||'')}"
             data-tel="${escapeAttr(r.telefon||'')}">${svgMail}</a>
          <a class="iconbtn i-wa" title="WhatsApp"
             data-mail="${escapeAttr(r.email||'')}"
             data-isim="${escapeAttr(r.isim||'')}"
             data-company="${escapeAttr(r.company_name||'')}"
             data-event="${escapeAttr(r.event||'')}"
             data-tel="${escapeAttr(r.telefon||'')}">${svgWA}</a>
          <a class="iconbtn i-transfer" title="Aktar" data-id="${r.id}">${svgMove}</a>
        </div>
      </td>
    `;
    tb.appendChild(tr);
  });

  // Durum değişimi (tabloda)
$$('.stsel').forEach(s=>{
  s.addEventListener('change', ()=>{
    const id = parseInt(s.dataset.id);
    const v  = parseInt(s.value);

    // görünümü anında renklendir
    s.classList.remove('st0','st1','st2','st3','st4');
    s.classList.add('st'+v);

    fetch('?api=status', {method:'POST', body:form({id, durum:v})})
      .then(r=>r.json()).then(j=>{ if(j.ok) load(); });
  });
});


  // Mail ikonları
  $$('.i-mail').forEach(b=>{
    b.addEventListener('click', ()=>{
      const email=b.dataset.mail||'';
      const isim=b.dataset.isim||'';
      const company=b.dataset.company||'';
      const event=b.dataset.event||'';
      const tel=b.dataset.tel||'';
      $('#mail_to').textContent = `Alıcı: ${email} — ${isim}`;
      $('#mail_subj').value=''; $('#mail_body').value='';
      $('#mail_send').dataset.to=email;
      $('#mail_send').dataset.isim=isim;
      $('#mail_send').dataset.company=company;
      $('#mail_send').dataset.event=event;
      $('#mail_send').dataset.tel=tel;
      show('m_mail'); fillTemplates();
    });
  });

  // WhatsApp ikonları
  $$('.i-wa').forEach(b=>{
    b.addEventListener('click', ()=>{
      const tel=b.dataset.tel||'';
      const isim=b.dataset.isim||'';
      const company=b.dataset.company||'';
      const event=b.dataset.event||'';
      const mail=b.dataset.mail||'';
      $('#wa_to').textContent = `Numara: ${tel} — ${isim}`;
      $('#wa_body').value='';
      $('#wa_open').dataset.tel=tel;
      $('#wa_open').dataset.isim=isim;
      $('#wa_open').dataset.company=company;
      $('#wa_open').dataset.event=event;
      $('#wa_open').dataset.email=mail;
      show('m_wa'); fillTemplates();
    });
  });

  // Aktarım ikonları
  $$('.i-transfer').forEach(b=>{
    b.addEventListener('click', ()=>{
      const id = parseInt(b.dataset.id);
      $$('.rowchk').forEach(c=>c.checked=false);
      const rowChk = tb.querySelector(`.rowchk[value="${id}"]`);
      if (rowChk) rowChk.checked = true;
      show('m_transfer');
    });
  });
  
// Not tıklama
$$('.note-pill').forEach(n=>{
  n.addEventListener('click', ()=>{
    const id = parseInt(n.dataset.id);

    // Her zaman sunucudan oku: entity karışıklığı yok, en taze veri gelir
    fetch(`?api=note_get&id=${id}`)
      .then(r=>r.json())
      .then(j=>{
        if (!j.ok) return;
        const text = j.note || '';
        const by   = n.dataset.by || ''; // ismi list SELECT'inde zaten döndürüyoruz
        const at   = j.at || '';

        $('#note_text').value = text;
        $('#note_meta').textContent = (by || at) ? `Son düzenleyen: ${by || '—'}${at ? ' • ' + at : ''}` : '';
        $('#note_save').dataset.id = id;

        show('m_note');
      });
  });
});


}

/* ========= Page Events ========= */
window.addEventListener('load', load);
$('#btn_reload')?.addEventListener('click', load);
$('#q')?.addEventListener('keyup', e=>{ if(e.key==='Enter') load(); });
$('#f_event')?.addEventListener('change', load);
$('#f_owner')?.addEventListener('change', load);
$('#f_sektor')?.addEventListener('change', load);
$('#f_durum')?.addEventListener('change', load); // <-- yeni: durum filtresi
$('#chk_all')?.addEventListener('change', e=>{ $$('.rowchk').forEach(c=>c.checked=e.target.checked); });

// Add form
$('#btn_add')?.addEventListener('click', ()=>{
  fetch('?api=add', {method:'POST', body:form({
    isim: $('#f_isim').value,
    telefon: $('#f_tel').value,
    email: $('#f_mail').value,
    company_name: $('#f_cmp').value,
    sektor: $('#f_sek').value,
    event: $('#f_evt').value
  })}).then(r=>r.json()).then(j=>{
    if(j.ok){
      const note = $('#add_note'); if (note) note.textContent = j.incremented ? 'Mevcut kaydın sayacı +1 (duplikat bulundu).' : 'Yeni kayıt eklendi.';
      $('#f_isim').value=$('#f_tel').value=$('#f_mail').value=$('#f_cmp').value=$('#f_sek').value=$('#f_evt').value='';
      load();
    } else { const note=$('#add_note'); if (note) note.textContent='Hata: '+(j.error||''); }
  });
});

// Transfer modalları
$('#btn_transfer_sel')?.addEventListener('click', ()=>{
  const ids = selIds();
  if (!ids.length) return alert('Seçim yapın.');
  show('m_transfer');
  $('#btn_do_transfer').onclick = ()=>{
    const target = parseInt($('#trg_user_sel')?.value || 0);
    const copy = $('#trg_copy').checked ? 1 : 0;
    if (!target) return alert('Hedef kullanıcı ID');
    fetch('?api=transfer', {method:'POST', body:form({mode:'selected', target, copy, ids})})
      .then(r=>r.json()).then(j=>{ if(j.ok){ hide('m_transfer'); load(); } else alert(j.error||'Hata'); });
  };
  $('#btn_do_transfer_event').onclick = ()=>{ alert('Bu buton "Bu Event’i Aktar" üstünden kullanılmalı.'); };
});

$('#btn_transfer_event')?.addEventListener('click', ()=>{
  const ev = $('#f_event').value;
  if (!ev) return alert('Önce listede bir Event filtresi seçiniz.');
  show('m_transfer');
  $('#btn_do_transfer_event').onclick = ()=>{
    const target = parseInt($('#trg_user_sel')?.value || 0);
    const copy = $('#trg_copy').checked ? 1 : 0;
    if (!target) return alert('Hedef kullanıcı ID');
    fetch('?api=transfer', {method:'POST', body:form({mode:'by_event', target, copy, event: ev})})
      .then(r=>r.json()).then(j=>{ if(j.ok){ hide('m_transfer'); load(); } else alert(j.error||'Hata'); });
  };
  $('#btn_do_transfer').onclick = ()=>{ alert('Bu buton "Seçilileri Aktar" ile kullanılmalı.'); };
});

// Mail template load/send
$('#mail_load')?.addEventListener('click', ()=>{
  const id = parseInt($('#mail_tpl').value||0);
  if (!id) return;
  fetch(`?api=mail_template_get&id=${id}`).then(r=>r.json()).then(j=>{
    if(j.ok && j.tpl){ $('#mail_subj').value=j.tpl.subject||''; $('#mail_body').value=j.tpl.body||''; }
  });
});
$('#mail_send')?.addEventListener('click', ()=>{
  const to = $('#mail_send').dataset.to;
  if (!to) return alert('Alıcı yok');
  let body = $('#mail_body').value||'';
  const subj = $('#mail_subj').value||'';
  const vars = {
    '{{isim}}': $('#mail_send').dataset.isim||'',
    '{{company}}': $('#mail_send').dataset.company||'',
    '{{event}}': $('#mail_send').dataset.event||'',
    '{{telefon}}': $('#mail_send').dataset.tel||'',
    '{{email}}': to
  };
  Object.keys(vars).forEach(k=>{ body = body.split(k).join(vars[k]); });
  fetch('?api=send_email', {method:'POST', body:form({to, subject:subj, body})})
    .then(r=>r.json()).then(j=>{ if(j.ok){ alert('Mail gönderildi.'); hide('m_mail'); } else alert(j.error||'Hata'); });
});

// WhatsApp template load/open
$('#wa_load')?.addEventListener('click', ()=>{
  const id = parseInt($('#wa_tpl').value||0);
  if (!id) return;
  fetch(`?api=wa_template_get&id=${id}`).then(r=>r.json()).then(j=>{
    if(j.ok && j.tpl){ $('#wa_body').value=j.tpl.body||''; }
  });
});
$('#wa_open')?.addEventListener('click', ()=>{
  let tel = ($('#wa_open').dataset.tel||'').replace(/\D+/g,'');
  if (!tel) return alert('Telefon yok');
  let text = $('#wa_body').value||'';
  const vars = {
    '{{isim}}': $('#wa_open').dataset.isim||'',
    '{{company}}': $('#wa_open').dataset.company||'',
    '{{event}}': $('#wa_open').dataset.event||'',
    '{{telefon}}': $('#wa_open').dataset.tel||'',
    '{{email}}': $('#wa_open').dataset.email||''
  };
  Object.keys(vars).forEach(k=>{ text = text.split(k).join(vars[k]); });
  const url = `https://wa.me/${tel}?text=${encodeURIComponent(text)}`;
  window.open(url, '_blank');
});

$('#note_save')?.addEventListener('click', ()=>{
  const id = parseInt($('#note_save').dataset.id || 0);
  const note = $('#note_text').value || '';
  if (!id) return;

  fetch('?api=note_set', {method:'POST', body:form({id, note})})
    .then(r=>r.json()).then(j=>{
      if (j.ok){ hide('m_note'); load(); }
      else alert(j.error || 'Hata');
    });
});

// ESC ile modalları kapat
document.addEventListener('keydown', (e)=>{ if(e.key==='Escape'){ hide('m_mail'); hide('m_wa'); hide('m_transfer'); }});
</script>


</body>
</html>
