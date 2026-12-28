<?php // Semua proses POST sesuai use case
$aksi = $_POST["aksi"];
$input = array_map("trim", $_POST);
$id = (int) ($input["id"] ?? 0);
cek(hash_equals(token(), $input["t"] ?? ""), "Sesi tidak valid");
$hak = [
    "profil" => "pasien",
    "ambil" => "pasien",
    "batal" => "pasien,petugas",
    "walkin" => "petugas",
    "naik" => "petugas",
    "panggil" => "petugas",
    "ulang" => "petugas",
    "lewati" => "petugas",
    "selesai" => "petugas",
    "poli" => "admin",
    "dokter" => "admin",
    "jadwal" => "admin",
    "petugas" => "admin",
    "hapus" => "admin",
];
if (isset($hak[$aksi])) {
    cek($user && str_contains($hak[$aksi], $user["peran"]), "Akses ditolak");
}
$akun = function ($peran) use ($db, $input) {
    cek(filter_var($input["email"], FILTER_VALIDATE_EMAIL), "E-mail tidak valid");
    cek(strlen($input["sandi"]) >= 8, "Kata sandi minimal 8 karakter");
    q(
        "INSERT INTO pengguna(nama,email,noTelepon,kataSandi,peran) VALUES(?,?,?,?,?)",
        $input["nama"],
        $input["email"],
        $input["telp"],
        password_hash($input["sandi"], PASSWORD_DEFAULT),
        $peran
    );
    return $db->insert_id;
};
$ant = fn($s) => one(
    "SELECT * FROM antrean WHERE idAntrean=? AND tanggal=CURDATE() AND FIND_IN_SET(status,?)",
    $id,
    $s
) ?? throw new Exception("Status antrean tidak sesuai");
$set = function ($s) use (&$id, $user) {
    q(
        "UPDATE antrean SET status=?,idPetugas=? WHERE idAntrean=?",
        $s,
        $user["peran"] == "petugas" ? $user["idPengguna"] : null,
        $id
    );
};
switch ($aksi) {
    case "daftar":
        cek(preg_match('/^\d{16}$/', $input["nik"]), "NIK harus 16 digit");
        $db->begin_transaction();
        q("INSERT INTO pasien VALUES(?,?,?)", $akun("pasien"), $input["nik"], $input["lahir"]);
        $db->commit();
        $msg = "Registrasi berhasil, silakan login";
        break;
    case "login":
        $x = one("SELECT * FROM pengguna WHERE email=?", $input["email"]);
        cek(
            $x && password_verify($input["sandi"], $x["kataSandi"]),
            "E-mail atau kata sandi salah"
        );
        session_regenerate_id(true);
        $_SESSION["id"] = $x["idPengguna"];
        $msg = "Selamat datang";
        break;
    case "logout":
        session_destroy();
        header("Location: index.php");
        exit();
    case "profil":
        q(
            "UPDATE pengguna SET nama=?,noTelepon=? WHERE idPengguna=?",
            $input["nama"],
            $input["telp"],
            $user["idPengguna"]
        );
        $msg = "Profil diperbarui";
        break;
    case "ambil":
        $msg = "Nomor antrean Anda: " . ambil($input["jadwal"], $user["idPengguna"]);
        break;
    case "walkin":
        $msg = "Nomor walk-in: " . ambil($input["jadwal"], null, $input["nama"]);
        break;
    case "batal":
        $x = $ant($user["peran"] == "pasien" ? "Menunggu" : "Menunggu");
        cek($user["peran"] != "pasien" || $x["idPasien"] == $user["idPengguna"], "Akses ditolak");
        $set("Dibatalkan");
        $msg = "Antrean dibatalkan";
        break;
    case "naik":
        $x = $ant("Menunggu");
        $y = one(
            "SELECT * FROM antrean WHERE idPoli=? AND tanggal=CURDATE() AND status='Menunggu' AND urutan<? ORDER BY urutan DESC LIMIT 1",
            $x["idPoli"],
            $x["urutan"]
        );
        if ($y) {
            q("UPDATE antrean SET urutan=? WHERE idAntrean=?", $y["urutan"], $id);
            q("UPDATE antrean SET urutan=? WHERE idAntrean=?", $x["urutan"], $y["idAntrean"]);
        }
        $msg = "Urutan diperbarui";
        break;
    case "panggil":
    case "ulang":
        $x =
            $aksi == "ulang"
                ? $ant("Dipanggil,Terlewat")
                : one(
                    "SELECT * FROM antrean WHERE idPoli=? AND tanggal=CURDATE() AND status='Menunggu' ORDER BY urutan LIMIT 1",
                    $id
                );
        cek($x, "Antrean habis");
        $id = $x["idAntrean"];
        $set("Dipanggil");
        q("UPDATE antrean SET waktuPanggil=NOW() WHERE idAntrean=?", $id);
        notif($id, "Nomor {$x["nomorAntrean"]} dipanggil, silakan menuju poli");
        $z = one(
            "SELECT * FROM antrean WHERE idPoli=? AND tanggal=CURDATE() AND status='Menunggu' ORDER BY urutan LIMIT 1",
            $x["idPoli"]
        );
        if ($z && $aksi == "panggil") {
            notif($z["idAntrean"], "Giliran Anda hampir tiba");
        }
        $msg = "Memanggil {$x["nomorAntrean"]}";
        break;
    case "lewati":
        $ant("Dipanggil");
        $set("Terlewat");
        $msg = "Ditandai terlewat";
        break;
    case "selesai":
        $ant("Dipanggil");
        $set("Selesai");
        $msg = "Pelayanan selesai";
        break;
    case "poli":
        $id
            ? q(
                "UPDATE poli SET namaPoli=?,kodePoli=? WHERE idPoli=?",
                $input["nama"],
                $input["kode"],
                $id
            )
            : q("INSERT INTO poli(namaPoli,kodePoli) VALUES(?,?)", $input["nama"], $input["kode"]);
        $msg = "Data poli disimpan";
        break;
    case "dokter":
        $id
            ? q(
                "UPDATE dokter SET namaDokter=?,spesialisasi=? WHERE idDokter=?",
                $input["nama"],
                $input["spes"],
                $id
            )
            : q(
                "INSERT INTO dokter(namaDokter,spesialisasi) VALUES(?,?)",
                $input["nama"],
                $input["spes"]
            );
        $msg = "Data dokter disimpan";
        break;
    case "jadwal":
        cek($input["mulai"] < $input["akhir"] && $input["kuota"] > 0, "Jam atau kuota tidak valid");
        cek(
            !one(
                "SELECT 1 x FROM jadwaldokter WHERE idDokter=? AND hari=? AND jamMulai<? AND jamSelesai>? AND idJadwal<>?",
                $input["dokter"],
                $input["hari"],
                $input["akhir"],
                $input["mulai"],
                $id
            ),
            "Jadwal dokter bentrok"
        );
        $v = [
            $input["poli"],
            $input["dokter"],
            $input["hari"],
            $input["mulai"],
            $input["akhir"],
            $input["kuota"],
        ];
        $id
            ? q(
                "UPDATE jadwaldokter SET idPoli=?,idDokter=?,hari=?,jamMulai=?,jamSelesai=?,kuota=? WHERE idJadwal=?",
                ...[...$v, $id]
            )
            : q(
                "INSERT INTO jadwaldokter(idPoli,idDokter,hari,jamMulai,jamSelesai,kuota) VALUES(?,?,?,?,?,?)",
                ...$v
            );
        $msg = "Jadwal disimpan";
        break;
    case "petugas":
        $db->begin_transaction();
        if ($id) {
            cek(filter_var($input["email"], FILTER_VALIDATE_EMAIL), "E-mail tidak valid");
            q(
                "UPDATE pengguna SET nama=?,email=?,noTelepon=? WHERE idPengguna=? AND peran='petugas'",
                $input["nama"],
                $input["email"],
                $input["telp"],
                $id
            );
            q("UPDATE petugas SET idPegawai=? WHERE idPengguna=?", $input["pegawai"], $id);
        } else {
            q("INSERT INTO petugas VALUES(?,?)", $akun("petugas"), $input["pegawai"]);
        }
        $db->commit();
        $msg = "Akun petugas disimpan";
        break;
    case "hapus":
        $jenis = $input["jenis"];
        $kol = ["poli" => "a.idPoli", "jadwal" => "a.idJadwal", "dokter" => "j.idDokter"];
        if (isset($kol[$jenis])) {
            cek(
                !one(
                    "SELECT 1 x FROM antrean a LEFT JOIN jadwaldokter j USING(idJadwal) WHERE {$kol[$jenis]}=? AND status IN('Menunggu','Dipanggil','Terlewat') AND tanggal>=CURDATE()",
                    $id
                ),
                "Masih ada antrean aktif"
            );
        }
        $sql = [
            "poli" => "DELETE FROM poli WHERE idPoli=?",
            "jadwal" => "DELETE FROM jadwaldokter WHERE idJadwal=?",
            "dokter" => "DELETE FROM dokter WHERE idDokter=?",
            "petugas" => "DELETE FROM pengguna WHERE idPengguna=? AND peran='petugas'",
        ];
        cek(isset($sql[$jenis]), "Aksi tidak dikenal");
        q($sql[$jenis], $id);
        $msg = "Data dihapus";
        break;
}
