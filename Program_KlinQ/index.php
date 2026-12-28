<?php require "lib.php";
$user = isset($_SESSION["id"])
    ? one("SELECT * FROM pengguna WHERE idPengguna=?", $_SESSION["id"])
    : null;
if ($_SERVER["REQUEST_METHOD"] == "POST") {
    try {
        $msg = "";
        require "aksi.php";
    } catch (mysqli_sql_exception $x) {
        $db->rollback();
        $msg = "Gagal: data sudah terdaftar, masih dipakai, atau tidak valid";
    } catch (Exception $x) {
        $db->rollback();
        $msg = $x->getMessage();
    }
    $_SESSION["msg"] = $msg;
    header("Location: index.php?h=" . urlencode($_GET["h"] ?? ""));
    exit();
}
$menu = [
    "pasien" => [
        "antrean" => "Antrean Saya",
        "ambil" => "Ambil Antrean",
        "jadwal" => "Poli & Jadwal",
        "riwayat" => "Riwayat",
        "profil" => "Profil",
    ],
    "petugas" => ["loket" => "Daftar Antrean"],
    "admin" => [
        "dashboard" => "Dashboard",
        "poli" => "Data Poli",
        "dokter" => "Dokter & Jadwal",
        "petugas" => "Akun Petugas",
        "laporan" => "Laporan",
    ],
];
$m = $user ? $menu[$user["peran"]] : ["login" => "Login", "daftar" => "Registrasi"];
$halaman = isset($m[$_GET["h"] ?? ""]) ? $_GET["h"] : array_key_first($m);
?><!doctype html><html lang=id><meta charset=utf-8><meta name=viewport content="width=device-width,initial-scale=1"><title>KlinQ</title><link rel=stylesheet href=style.css>
<?php if (in_array($halaman, ["antrean", "loket", "dashboard"])) {
    echo '<script>setInterval(()=>{if(!document.activeElement.matches("input,select"))location.reload()},5000)</script>';
} ?>
<header><b>KlinQ</b><nav><?php
foreach ($m as $k => $v) {
    echo "<a href='?h=$k'" . ($k == $halaman ? " class=on" : "") . ">$v</a>";
}
if ($user) {
    echo form("logout", "Keluar");
}
?></nav></header><main>
<?php
if (!empty($_SESSION["msg"])) {
    echo "<p class=msg>" . e($_SESSION["msg"]) . "</p>";
    unset($_SESSION["msg"]);
}
echo "<h1>{$m[$halaman]}</h1>";
require "halaman.php";

