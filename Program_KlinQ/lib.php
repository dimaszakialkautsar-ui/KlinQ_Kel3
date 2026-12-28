<?php // Koneksi, sesi, dan fungsi bantu
session_start();
date_default_timezone_set("Asia/Jakarta");
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(
    getenv("DB_HOST") ?: "localhost",
    getenv("DB_USER") ?: "root",
    getenv("DB_PASS") ?: "",
    "klinq"
);
$db->query("SET time_zone='+07:00'");
// Menjalankan query dengan prepared statement
function q($s, ...$p)
{
    global $db;
    $t = $db->prepare($s);
    $t->execute($p);
    $r = $t->get_result();
    return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
}
// Mengambil satu baris data
function one($s, ...$p)
{
    return q($s, ...$p)[0] ?? null;
}
// Mencegah XSS saat menampilkan teks
function e($v)
{
    return htmlspecialchars((string) $v);
}
// Menghentikan proses jika syarat tidak terpenuhi
function cek($ok, $m)
{
    if (!$ok) {
        throw new Exception($m);
    }
}
function today()
{
    return date("Y-m-d");
}
function hari()
{
    return ["Minggu", "Senin", "Selasa", "Rabu", "Kamis", "Jumat", "Sabtu"][date("w")];
}
// Menyimpan notifikasi untuk suatu antrean
function notif($id, $m)
{
    q("INSERT INTO notifikasi(idAntrean,pesan) VALUES(?,?)", $id, $m);
}
// Token pengaman form (CSRF)
function token()
{
    return $_SESSION["t"] ??= bin2hex(random_bytes(16));
}
// Tombol/form POST
function form($aksi, $label, $tersembunyi = [], $isi = "")
{
    $html =
        "<form method=post><input type=hidden name=aksi value=$aksi><input type=hidden name=t value=" .
        token() .
        ">";
    foreach ($tersembunyi as $k => $v) {
        $html .= "<input type=hidden name=$k value='" . e($v) . "'>";
    }
    return $html . $isi . "<button>$label</button></form>";
}
function in($n, $l, $v = "", $type = "text")
{
    return "<label>$l<input name=$n type=$type value='" .
        e($v) .
        "' " .
        ($type == "password" && $v === null ? "" : "required") .
        "></label>";
}
function pilih($n, $l, $rows, $id, $nama, $sel = "")
{
    $html = "<label>$l<select name=$n>";
    foreach ($rows as $r) {
        $html .=
            "<option value='" .
            e($r[$id]) .
            "'" .
            ($r[$id] == $sel ? " selected" : "") .
            ">" .
            e($r[$nama]) .
            "</option>";
    }
    return "$html</select></label>";
}
// Membuat tabel HTML
function tabel($head, $rows)
{
    if (!$rows) {
        return "<p>Belum ada data.</p>";
    }
    $html = "<div class=scroll><table><tr><th>" . implode("<th>", $head) . "</tr>";
    foreach ($rows as $r) {
        $html .= "<tr><td>" . implode("<td>", $r) . "</tr>";
    }
    return "$html</table></div>";
}
// Daftar jadwal beserta sisa kuota hari ini
function jadwal($w = "1")
{
    return q(
        "SELECT j.*,p.namaPoli,p.kodePoli,d.namaDokter,CONCAT(p.namaPoli,' - ',d.namaDokter,' (',j.hari,')') label,j.kuota-(SELECT COUNT(*) FROM antrean a WHERE a.idJadwal=j.idJadwal AND tanggal=CURDATE() AND status<>'Dibatalkan') sisa FROM jadwaldokter j JOIN poli p USING(idPoli) JOIN dokter d USING(idDokter) WHERE $w ORDER BY p.namaPoli,FIELD(hari,'Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu')"
    );
}
// UC-05 & UC-10: nomor unik, dikunci per poli
// UC-05 dan UC-10: membuat nomor antrean
function ambil($idJ, $pasien, $walkin = null)
{
    global $db;
    $j = one("SELECT * FROM jadwaldokter WHERE idJadwal=? AND hari=?", $idJ, hari());
    cek($j, "Jadwal tidak tersedia hari ini");
    $db->begin_transaction();
    $p = one("SELECT * FROM poli WHERE idPoli=? FOR UPDATE", $j["idPoli"]);
    cek(jadwal("j.idJadwal=" . (int) $idJ)[0]["sisa"] > 0, "Kuota penuh, pilih jadwal lain");
    if ($pasien) {
        cek(
            !one(
                "SELECT 1 x FROM antrean WHERE idPasien=? AND idJadwal=? AND tanggal=? AND status IN('Menunggu','Dipanggil','Terlewat')",
                $pasien,
                $idJ,
                today()
            ),
            "Anda sudah punya antrean aktif pada jadwal ini"
        );
    }
    $n = one(
        "SELECT COUNT(*)+1 n,COALESCE(MAX(urutan),0)+1 u FROM antrean WHERE idPoli=? AND tanggal=?",
        $j["idPoli"],
        today()
    );
    $no = $p["kodePoli"] . str_pad($n["n"], 3, "0", STR_PAD_LEFT);
    q(
        "INSERT INTO antrean(idPasien,namaWalkin,idPoli,idJadwal,nomorAntrean,urutan,tanggal) VALUES(?,?,?,?,?,?,?)",
        $pasien,
        $walkin,
        $j["idPoli"],
        $idJ,
        $no,
        $n["u"],
        today()
    );
    notif($db->insert_id, "Nomor antrean $no berhasil dibuat");
    $db->commit();
    return $no;
}
