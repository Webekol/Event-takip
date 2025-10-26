<?php
	include 'genel/header.php' ;
	require 'genel/status.php';
  require 'genel/status.php';
	require 'inc/_global/config.php'; 
	require 'inc/get_started/landing/config.php';
	require 'inc/_global/views/head_start.php'; 
	$one->l_m_content = 'boxed';
	$one->get_css('js/plugins/datatables-bs5/css/dataTables.bootstrap5.min.css'); 
	$one->get_css('js/plugins/datatables-buttons-bs5/css/buttons.bootstrap5.min.css'); 
	$one->get_css('js/plugins/datatables-responsive-bs5/css/responsive.bootstrap5.min.css'); 
	$one->get_css('js/plugins/bootstrap-datepicker/css/bootstrap-datepicker3.min.css');
	$one->get_css('js/plugins/select2/css/select2.min.css'); 
	$one->get_css('js/plugins/ion-rangeslider/css/ion.rangeSlider.css'); 
	$one->get_css('js/plugins/dropzone/min/dropzone.min.css'); 
	$one->get_css('js/plugins/flatpickr/flatpickr.min.css'); 
	require 'inc/_global/views/head_end.php'; 
	require 'inc/_global/views/page_start.php'; 
	if (yetkikontrol()!="yetkili") {
		header("location:index.php?durum=izinsiz");
		exit;
	};
 global $db, $id1;


header('X-Content-Type-Options: nosniff');

function strip_bom($s){ return preg_replace('/^\xEF\xBB\xBF/', '', (string)$s); }

function deaccent($s) {
    $map = [
        'İ'=>'I','I'=>'I','ı'=>'i','ş'=>'s','Ş'=>'S','ğ'=>'g','Ğ'=>'G','ç'=>'c','Ç'=>'C','ö'=>'o','Ö'=>'O','ü'=>'u','Ü'=>'U',
        'á'=>'a','à'=>'a','ä'=>'a','â'=>'a','Á'=>'A','À'=>'A','Ä'=>'A','Â'=>'A',
        'é'=>'e','è'=>'e','ë'=>'e','ê'=>'e','É'=>'E','È'=>'E','Ë'=>'E','Ê'=>'E',
        'ó'=>'o','ò'=>'o','ö'=>'o','ô'=>'o','Ó'=>'O','Ò'=>'O','Ö'=>'O','Ô'=>'O',
        'ú'=>'u','ù'=>'u','ü'=>'u','û'=>'u','Ú'=>'U','Ù'=>'U','Ü'=>'U','Û'=>'U',
        'ñ'=>'n','Ñ'=>'N'
    ];
    $s = strtr($s, $map);
    return preg_replace('/[^\x20-\x7E]/', '', $s);
}
function norm_key($s) {
    $s = strip_bom($s);
    $s = trim($s);
    $s = mb_strtolower($s, 'UTF-8');
    $s = deaccent($s);
    $s = preg_replace('/\s+/', ' ', $s);
    return $s;
}

// Fancy/compat karakterleri düz Latin’e indiren güvenli temizleyici
function sanitize_text($s) {
    $s = (string)$s;
    if (class_exists('Normalizer')) {
        $s = Normalizer::normalize($s, Normalizer::FORM_KC);
    }
    $s = preg_replace('/[\x{200B}-\x{200D}\x{2060}\x{FEFF}]/u', '', $s); // zero-width
    $s = preg_replace('/\p{Mn}+/u', '', $s); // combining marks
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s); // ctrl
    $s = preg_replace('/\s+/u', ' ', trim($s));
    $s = preg_replace('/[^\p{L}\p{N}\s\.\-_,&\/\(\)\'"]/u', '', $s);
    return $s;
}

function detect_bom_encoding($path) {
    $fh = @fopen($path, 'rb');
    if (!$fh) return ['UTF-8', null];
    $bom = fread($fh, 4);
    fclose($fh);
    if (strncmp($bom, "\xFF\xFE", 2) === 0) return ['UTF-16LE', "\xFF\xFE"];
    if (strncmp($bom, "\xFE\xFF", 2) === 0) return ['UTF-16BE', "\xFE\xFF"];
    if (strncmp($bom, "\xEF\xBB\xBF", 3) === 0) return ['UTF-8', "\xEF\xBB\xBF"];
    return ['UTF-8', null];
}

function open_csv_utf8_handle($path, &$delimiter, &$rawHeader) {
    [$enc, $bom] = detect_bom_encoding($path);

    if ($enc === 'UTF-16LE' || $enc === 'UTF-16BE') {
        $fh = @fopen($path, 'r');
        if (!$fh) throw new RuntimeException('CSV açılamadı.');
        $filter = 'convert.iconv.'.$enc.'/UTF-8';
        stream_filter_append($fh, $filter);

        $delimiter = "\t";
        $rawHeader = fgetcsv($fh, 0, $delimiter);
        if (!$rawHeader || count($rawHeader) <= 1) {
            rewind($fh); stream_filter_append($fh, $filter);
            $rawHeader = fgetcsv($fh, 0, ';');
            if ($rawHeader && count($rawHeader) > 1) { $delimiter = ';'; return [$fh, $delimiter, $rawHeader]; }
            rewind($fh); stream_filter_append($fh, $filter);
            $rawHeader = fgetcsv($fh, 0, ',');
            if ($rawHeader && count($rawHeader) > 1) { $delimiter = ','; return [$fh, $delimiter, $rawHeader]; }
            rewind($fh); stream_filter_append($fh, $filter);
            $rawHeader = fgetcsv($fh, 0, "\t");
        }
        return [$fh, $delimiter, $rawHeader];
    }

    $line = '';
    $fh0 = @fopen($path, 'r');
    if ($fh0) { $line = fgets($fh0); fclose($fh0); }
    $cTab = substr_count($line, "\t");
    $cSem = substr_count($line, ';');
    $cCom = substr_count($line, ',');
    $delimiter = ($cTab >= $cSem && $cTab >= $cCom) ? "\t" : (($cSem > $cCom) ? ';' : ',');

    $fh = @fopen($path, 'r');
    if (!$fh) throw new RuntimeException('CSV açılamadı.');
    $rawHeader = fgetcsv($fh, 0, $delimiter);
    if (!$rawHeader || count($rawHeader) <= 1) {
        foreach (["\t","; ", ";", ","] as $d) {
            rewind($fh);
            $rawHeader = fgetcsv($fh, 0, $d);
            if ($rawHeader && count($rawHeader) > 1) { $delimiter = $d; break; }
        }
    }
    return [$fh, $delimiter, $rawHeader];
}

function normalize_phone($raw) {
    $raw = trim((string)$raw);
    if ($raw === '') return '';
    $raw = preg_replace('/^(?:p|tel|phone)\s*:\s*/i', '', $raw);
    if (preg_match('/\+[\d\s().-]+/', $raw, $m)) {
        $digits = preg_replace('/\D+/', '', $m[0]);
        return $digits ? ('+'.$digits) : '';
    }
    $digits = preg_replace('/\D+/', '', $raw);
    if ($digits === '') return '';
    if (strpos($digits, '00') === 0) return '+' . substr($digits, 2);
    return $digits;
}
function phone_core($s){ return preg_replace('/\D+/', '', (string)$s); }

function safe_val($row, $i) { return ($i !== null && isset($row[$i])) ? trim((string)$row[$i]) : ''; }

$action = $_POST['action'] ?? '';
?>
<!doctype html>
<html lang="tr">
<head>
<meta charset="utf-8">
<title>k_esnaf_takip_import — CSV</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
/* === Açık Tema (beyaz ağırlıklı) === */
:root{
  --bg: #f9fafb;
  --card-bg: #fff;
  --text: #111827;
  --muted: #6b7280;
  --border: #e5e7eb;
  --primary: #2563eb;
  --primary-hover:#1d4ed8;
  --success:#16a34a;
  --warn:#eab308;
  --danger:#ef4444;
}

html,body{height:100%}
body{
  font-family: system-ui, -apple-system, Segoe UI, Roboto, Ubuntu, Arial, sans-serif;
  margin:0;
  background: var(--bg);
  color: var(--text);
}
.content{max-width: 1100px; margin: 24px auto; padding: 0 16px;}

.card{
  background: var(--card-bg);
  border: 1px solid var(--border);
  border-radius: 12px;
  padding: 20px;
  box-shadow: 0 2px 6px rgba(0,0,0,.04);
}

h1{font-size: 22px; margin: 0 0 14px}
.row{margin-top:16px}

.btn{
  background: var(--primary);
  border: 1px solid var(--primary);
  color:#fff;
  padding:10px 14px;
  border-radius:10px;
  cursor:pointer;
  font-weight:600;
  transition: background .2s ease, box-shadow .2s ease, transform .02s ease;
}
.btn:hover{ background: var(--primary-hover); }
.btn:active{ transform: translateY(1px); }

input[type=file], input[type=text], input[type=email], textarea, select{
  width:100%;
  background:#fff;
  color:var(--text);
  border:1px solid var(--border);
  border-radius:10px;
  padding:10px 12px;
}
input[type=file]{border-style: dashed;}
input:focus, textarea:focus, select:focus{
  outline:none;
  border-color: var(--primary);
  box-shadow: 0 0 0 2px rgba(37,99,235,.15);
}

.table{
  width:100%;
  border-collapse: collapse;
  margin-top:12px;
  font-size:14px;
  background:#fff;
  border:1px solid var(--border);
  border-radius: 10px;
  overflow:hidden;
}
.table thead th{
  background:#f3f4f6;
  color:var(--text);
  border-bottom:1px solid var(--border);
  padding:10px 8px;
  text-align:left;
}
.table td{
  border-bottom:1px solid var(--border);
  padding:10px 8px;
  vertical-align: top;
}
.table tr:last-child td{ border-bottom:none; }

.badge{
  display:inline-block;
  font-size:12px;
  padding:4px 10px;
  border-radius:999px;
  background:#f3f4f6;
  color:var(--text);
  border:1px solid var(--border);
}

.ok{color: var(--success)}
.warn{color: var(--warn)}
.err{color: var(--danger)}
.small{font-size:12px;color:var(--muted)}

kbd,code{
  background:#f3f4f6;
  border:1px solid var(--border);
  border-radius:6px;
  padding:2px 6px;
  color:#111827;
}

/* “Yeni Yükleme” butonu (a.btn-link) */
.a-btn{
  display:inline-block;
  background: var(--primary);
  color:#fff !important;
  padding:12px 24px;
  border-radius:10px;
  font-weight:600;
  letter-spacing:.3px;
  text-decoration:none;
  box-shadow:0 2px 10px rgba(37,99,235,.25);
  transition: background .2s ease, transform .02s ease, box-shadow .2s ease;
}
.a-btn:hover{ background: var(--primary-hover); box-shadow:0 4px 14px rgba(37,99,235,.28); }
.a-btn:active{ transform: translateY(1px); }
.table thead th{ position: sticky; top: 0; z-index: 1; }
::placeholder{ color:#9ca3af; }


</style>

</head>
<body>
	<div class="content">
		<div class="block block-rounded">
					<div class="block-content block-content-full">
<div class="card">
  <h1>k_esnaf_takip_import — CSV İçe Aktarma</h1>

<?php if ($action !== 'import'): ?>
  <form method="post" enctype="multipart/form-data">
    <input type="hidden" name="action" value="import">
    <div class="row"><input type="file" name="csv" accept=".csv,text/csv"></div>
    <div class="row"><button class="btn" type="submit">İçe Aktar</button></div>
    <p class="small">Duplikatte ekleme yok, <code>bas_vur_dur</code> +1. Fancy yazılar sadeleştirilir. CSV <code>event</code> DB <code>`event`</code>’e yazılır.</p>
  </form>
<?php else: ?>
<?php
try {
    if (!isset($_FILES['csv']) || $_FILES['csv']['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('CSV yüklenemedi.');
    }
    $csvTmp  = $_FILES['csv']['tmp_name'];
    $csvName = $_FILES['csv']['name'] ?? 'upload.csv';

    // Handle + Delimiter + Header
    $delimiter = "\t"; $rawHeader = [];
    [$fh, $delimiter, $rawHeader] = open_csv_utf8_handle($csvTmp, $delimiter, $rawHeader);
    if (!$rawHeader || count($rawHeader) <= 1) throw new RuntimeException('Başlık satırı okunamadı.');

    // Header normalize + alias
    $normHeader = array_map('norm_key', $rawHeader);
    $aliases = [
        'created_time' => ['created_time','created time','createdtime','created-date','created at'],
        'hangi_sektörde_faaliyet_gösteriyorsunuz?' => [
            'hangi_sektörde_faaliyet_gösteriyorsunuz?','hangi sektorde faaliyet gosteriyorsunuz?','hangi_sektorde_faaliyet_gosteriyorsunuz?','hangi sektor faaliyet','sektorunuz','sektor?','hangi sektorde faaliyet gosteriyorsunuz'
        ],
        'full_name'    => ['full_name','full name','fullname','ad soyad','adi soyadi','name'],
        'phone_number' => ['phone_number','phone number','telefon','telefon no','phone','mobile','gsm'],
        'email'        => ['email','e-mail','mail','e posta','eposta','e_posta'],
        'company_name' => ['company_name','company name','firma','firma adi','sirket','company'],
        'event'        => ['event','etkinlik','etkinlik adi','etkinlik adı'], // CSV event
    ];
    $index = [];
    foreach ($aliases as $target => $alts) {
        $found = null;
        foreach ($alts as $alt) {
            $needle = norm_key($alt);
            $pos = array_search($needle, $normHeader, true);
            if ($pos !== false) { $found = $pos; break; }
        }
        $index[$target] = $found; // int|null
    }

    // DB
    if (!isset($db) || !($db instanceof PDO)) throw new RuntimeException('PDO $db bulunamadı.');
    if (!isset($id1)) throw new RuntimeException('kul_id ($id1) bulunamadı.');
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

 // Duplikat arama (telefon_norm *veya* core-rakam eşleşmesi)
$selByPhone = $db->prepare("
  SELECT id, bas_vur_dur
  FROM k_esnaf_takip_import
  WHERE kul_id=:kul_id
    AND (
      telefon_norm = :telefon_norm
      OR REPLACE(REPLACE(REPLACE(telefon_norm, '+',''), ' ', ''), '-', '') = :tel_core
    )
  LIMIT 1
");

// E-posta için (boş değilse)
$selByEmail = $db->prepare("
  SELECT id, bas_vur_dur
  FROM k_esnaf_takip_import
  WHERE kul_id=:kul_id
    AND email_norm = :email_norm
  LIMIT 1
");


    // Sayaç artır (+ event'i de güncelle)
    $incCounter = $db->prepare("
        UPDATE k_esnaf_takip_import
           SET bas_vur_dur = bas_vur_dur + 1,
               `event`     = :event,
               source_file = :source_file,
               last_seen_at = NOW()
         WHERE id = :id
    ");

    // Insert (event dahil)
    $ins = $db->prepare("
        INSERT INTO k_esnaf_takip_import
        (kul_id, isim, telefon, email, telefon_norm, email_norm, sektor, company_name, `event`, source_file, created_at, bas_vur_dur, last_seen_at)
        VALUES
        (:kul_id, :isim, :telefon, :email, :telefon_norm, :email_norm, :sektor, :company_name, :event, :source_file, :created_at, 1, NOW())
    ");

    $total=0; $inserted=0; $incremented=0; $skipped_empty=0; $errors=0; $preview=[];

    $db->beginTransaction();
    try {
        while (($row = fgetcsv($fh, 0, $delimiter)) !== false) {
            $total++;

            $created_time = safe_val($row, $index['created_time']);
            $sektor_raw   = safe_val($row, $index['hangi_sektörde_faaliyet_gösteriyorsunuz?']);
            $full_name_raw= safe_val($row, $index['full_name']);
            $phone_raw    = safe_val($row, $index['phone_number']);
            $email        = safe_val($row, $index['email']);
            $company_raw  = safe_val($row, $index['company_name']);
            $event_raw    = safe_val($row, $index['event']);

            if ($full_name_raw==='' && $phone_raw==='' && $email==='' && $sektor_raw==='' && $company_raw==='' && $event_raw==='') {
                $skipped_empty++; continue;
            }

            // created_at
            $created_at = null;
            if ($created_time !== '') {
                $ts = strtotime($created_time);
                if ($ts !== false) $created_at = date('Y-m-d H:i:s', $ts);
            }
            if (!$created_at) $created_at = date('Y-m-d H:i:s');

            // Telefon (temizlenmiş değer görünür alana da yazılır)
            $telefon_norm = normalize_phone($phone_raw);
            $telefon      = $telefon_norm;

            // Metinleri temizle
            $full_name = sanitize_text($full_name_raw);
            $company   = sanitize_text($company_raw);
            $sektor    = sanitize_text($sektor_raw);
            $event     = sanitize_text($event_raw);

            // Email norm
            $email_norm = mb_strtolower($email, 'UTF-8');

            // Duplikat kontrol (önce telefon, bulunamazsa email)
$isDup = false; $dupRow = null;

// telefon çekirdeğini hazırla
$tel_core = phone_core($telefon_norm);

if ($telefon_norm !== '') {
    $selByPhone->execute([
        ':kul_id'       => $id1,
        ':telefon_norm' => $telefon_norm,
        ':tel_core'     => $tel_core,
    ]);
    $dupRow = $selByPhone->fetch(PDO::FETCH_ASSOC);
    $isDup = (bool)$dupRow;
}

// Telefonla bulunamadıysa ve email doluysa email'le dene
if (!$isDup && $email_norm !== '') {
    $selByEmail->execute([':kul_id'=>$id1, ':email_norm'=>$email_norm]);
    $dupRow = $selByEmail->fetch(PDO::FETCH_ASSOC);
    $isDup = (bool)$dupRow;
}


            if ($isDup) {
                // Ekleme yok; sayaç +1 ve event'i güncelle (son başvurudaki etkinlik)
                $incCounter->execute([
                    ':id'          => $dupRow['id'],
                    ':event'       => $event,
                    ':source_file' => $csvName,
                ]);
                $incremented++;
                if (count($preview)<20) {
                    $preview[] = [
                        'İSİM'=>$full_name, 'TEL'=>$telefon, 'E-POSTA'=>$email, 'SEKTÖR'=>$sektor, 'EVENT'=>$event,
                        'DURUM'=>'Mevcut kaydın bas_vur_dur +1 (event güncellendi)'
                    ];
                }
                continue;
            }

            // İlk kayıt: insert (event dahil)
            $ins->execute([
                ':kul_id'       => $id1,
                ':isim'         => $full_name,
                ':telefon'      => $telefon,
                ':email'        => $email,
                ':telefon_norm' => $telefon_norm,
                ':email_norm'   => $email_norm,
                ':sektor'       => $sektor,
                ':company_name' => $company,
                ':event'        => $event,
                ':source_file'  => $csvName,
                ':created_at'   => $created_at,
            ]);
            $inserted++;
            if (count($preview)<20) {
                $preview[] = [
                    'İSİM'=>$full_name, 'TEL'=>$telefon, 'E-POSTA'=>$email, 'SEKTÖR'=>$sektor, 'EVENT'=>$event,
                    'DURUM'=>'Eklendi (bas_vur_dur = 1)'
                ];
            }
        }
        $db->commit();
    } catch (Throwable $te) {
        $db->rollBack();
        fclose($fh);
        throw $te;
    }
    fclose($fh);

    // Rapor
    echo '<p><span class="badge">ÖZET</span></p>';
    echo '<table class="table">';
    echo '<tr><th>Toplam Satır</th><td>'.$total.'</td></tr>';
    echo '<tr><th>Yeni Eklenen</th><td class="ok">'.$inserted.'</td></tr>';
    echo '<tr><th>Sayacı Artan (duplikat)</th><td class="warn">'.$incremented.'</td></tr>';
    echo '<tr><th>Boş/Geçersiz Atlanan</th><td>'.$skipped_empty.'</td></tr>';
    echo '<tr><th>Hata</th><td class="err">0</td></tr>';
    echo '</table>';

    // Başlık eşleşmesi
    echo '<p><span class="badge">Başlık Eşleşmesi</span></p>';
    echo '<table class="table"><thead><tr><th>Hedef</th><th>İndeks</th><th>CSV Başlığı</th></tr></thead><tbody>';
    foreach (['created_time','hangi_sektörde_faaliyet_gösteriyorsunuz?','full_name','phone_number','email','company_name','event'] as $k){
        $i = $index[$k];
        $csvNameShown = ($i!==null && isset($rawHeader[$i])) ? htmlspecialchars($rawHeader[$i]) : '<span class="err">Bulunamadı</span>';
        echo '<tr><td><code>'.htmlspecialchars($k).'</code></td><td>'.($i===null?'—':$i).'</td><td>'.$csvNameShown.'</td></tr>';
    }
    echo '</tbody></table>';

    if (!empty($preview)) {
        echo '<p><span class="badge">ÖRNEK İŞLENENLER (ilk 20)</span></p>';
        echo '<table class="table"><thead><tr><th>İSİM</th><th>TEL</th><th>E-POSTA</th><th>SEKTÖR</th><th>EVENT</th><th>DURUM</th></tr></thead><tbody>';
        foreach ($preview as $p) {
            echo '<tr><td>'.htmlspecialchars($p['İSİM']).'</td><td>'.htmlspecialchars($p['TEL']).'</td><td>'.htmlspecialchars($p['E-POSTA']).'</td><td>'.htmlspecialchars($p['SEKTÖR']).'</td><td>'.htmlspecialchars($p['EVENT']).'</td><td>'.htmlspecialchars($p['DURUM']).'</td></tr>';
        }
        echo '</tbody></table>';
    }

    echo '<p class="small">Kaynak: <code>'.htmlspecialchars($csvName).'</code> | Ayraç: <code>'.($delimiter==="\t"?'TAB':$delimiter).'</code></p>';
echo '<div style="margin-top:24px;text-align:center;">
  <a href="ex_esnaf_takip_import" class="a-btn">🔄 Yeni Yükleme</a>
</div>';



} catch (Throwable $e) {
    echo '<p class="err"><strong>Hata:</strong> '.htmlspecialchars($e->getMessage()).'</p>';
    echo '<p><a href="'.htmlspecialchars($_SERVER['PHP_SELF']).'" class="btn">Geri Dön</a></p>';
}
?>
<?php endif; ?>
</div>
</div>
</div>
</div>
</body>
</html>
<!-- END Page Content -->
<?php require 'inc/_global/views/page_end.php'; ?>
<?php require 'inc/_global/views/footer_start.php'; ?>
<!-- jQuery (required for DataTables plugin) -->
<?php $one->get_js('js/lib/jquery.min.js'); ?>
<!-- Page JS Plugins -->
<?php $one->get_js('js/plugins/datatables/jquery.dataTables.min.js'); ?>
<?php $one->get_js('js/plugins/datatables-bs5/js/dataTables.bootstrap5.min.js'); ?>
<?php $one->get_js('js/plugins/datatables-responsive/js/dataTables.responsive.min.js'); ?>
<?php $one->get_js('js/plugins/datatables-responsive-bs5/js/responsive.bootstrap5.min.js'); ?>
<?php $one->get_js('js/plugins/datatables-buttons/dataTables.buttons.min.js'); ?>
<?php $one->get_js('js/plugins/datatables-buttons-bs5/js/buttons.bootstrap5.min.js'); ?>
<?php $one->get_js('js/plugins/datatables-buttons-jszip/jszip.min.js'); ?>
<?php $one->get_js('js/plugins/datatables-buttons-pdfmake/pdfmake.min.js'); ?>
<?php $one->get_js('js/plugins/datatables-buttons-pdfmake/vfs_fonts.js'); ?>
<?php $one->get_js('js/plugins/datatables-buttons/buttons.print.min.js'); ?>
<?php $one->get_js('js/plugins/datatables-buttons/buttons.html5.min.js'); ?>
<!-- Page JS Code -->
<?php $one->get_js('js/pages/be_tables_datatables.min.js'); ?>
<!-- Page JS Helpers (Flatpickr + BS Datepicker + BS Maxlength + Select2 + Masked Inputs + Ion Range Slider plugins) -->
<?php $one->get_js('js/plugins/flatpickr/flatpickr.min.js'); ?>
<?php $one->get_js('js/plugins/bootstrap-datepicker/js/bootstrap-datepicker.min.js'); ?>
<?php $one->get_js('js/plugins/bootstrap-maxlength/bootstrap-maxlength.min.js'); ?>
<?php $one->get_js('js/plugins/select2/js/select2.full.min.js'); ?>
<?php $one->get_js('js/plugins/jquery.maskedinput/jquery.maskedinput.min.js'); ?>
<?php $one->get_js('js/plugins/ion-rangeslider/js/ion.rangeSlider.min.js'); ?>
<?php $one->get_js('js/plugins/dropzone/min/dropzone.min.js'); ?>
<script>One.helpersOnLoad(['js-flatpickr', 'jq-datepicker', 'jq-maxlength', 'jq-select2', 'jq-masked-inputs', 'jq-rangeslider']);</script>
<script>
  $(function () {
    // Var olan DataTable'ı durdur (çalışıyorsa)
    if ($.fn.DataTable.isDataTable('.js-dataTable-responsive')) {
      $('.js-dataTable-responsive').DataTable().destroy();
    }

    // DataTable'ı yeniden başlat, id'ye göre sıralama ekle
    $('.js-dataTable-responsive').DataTable({
      order: [[1, 'asc']]
    });
  });
</script>

<?php require 'inc/_global/views/footer_end.php'; ?>		