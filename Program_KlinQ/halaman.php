<?php // Tampilan tiap menu
$edit = (int) ($_GET["edit"] ?? 0);
$tombolHapus = fn($j, $id) => form("hapus", "Hapus", ["jenis" => $j, "id" => $id]);
$tombolUbah = fn($id) => "<a href='?h=$halaman&edit=$id'>Ubah</a>";
switch ($halaman) {
    case "login":
        echo form(
            "login",
            "Masuk",
            [],
            in("email", "E-mail", "", "email") . in("sandi", "Kata sandi", "", "password")
        );
        break;
    case "daftar":
        echo form(
            "daftar",
            "Daftar",
            [],
            in("nama", "Nama") .
                in("nik", "NIK") .
                in("lahir", "Tanggal lahir", "", "date") .
                in("telp", "Nomor telepon") .
                in("email", "E-mail", "", "email") .
                in("sandi", "Kata sandi", "", "password")
        );
        break;
    case "profil":
        echo form(
            "profil",
            "Simpan",
            [],
            in("nama", "Nama", $user["nama"]) . in("telp", "Nomor telepon", $user["noTelepon"])
        );
        break;
    case "jadwal":
        $poli = (int) ($_GET["poli"] ?? 0);
        foreach (q("SELECT * FROM poli") as $p) {
            echo "<a class=chip href='?h=jadwal&poli={$p["idPoli"]}'>" . e($p["namaPoli"]) . "</a>";
        }
        if ($poli) {
            echo tabel(
                ["Dokter", "Hari", "Jam", "Sisa kuota hari ini"],
                array_map(
                    fn($j) => [
                        e($j["namaDokter"]),
                        $j["hari"],
                        substr($j["jamMulai"], 0, 5) . "-" . substr($j["jamSelesai"], 0, 5),
                        $j["hari"] == hari() ? $j["sisa"] : "-",
                    ],
                    jadwal("j.idPoli=$poli")
                )
            );
        }
        break;
    case "ambil":
        $j = jadwal("j.hari='" . hari() . "'");
        foreach ($j as &$r) {
            $r["label"] .= " - sisa {$r["sisa"]}";
        }
        unset($r);
        echo $j
            ? form(
                "ambil",
                "Ambil Nomor",
                [],
                pilih("jadwal", "Poli, dokter, jadwal", $j, "idJadwal", "label")
            )
            : "<p>Jadwal belum tersedia.</p>";
        break;
    case "antrean":
        $r = q(
            "SELECT a.*,namaPoli FROM antrean a JOIN poli USING(idPoli) WHERE idPasien=? AND tanggal=CURDATE() AND status IN('Menunggu','Dipanggil','Terlewat')",
            $user["idPengguna"]
        );
        if (!$r) {
            echo "<p>Belum ada antrean aktif.</p>";
        }
        foreach ($r as $x) {
            $now = one(
                "SELECT nomorAntrean n FROM antrean WHERE idPoli=? AND tanggal=CURDATE() AND waktuPanggil IS NOT NULL ORDER BY waktuPanggil DESC LIMIT 1",
                $x["idPoli"]
            );
            $d = one(
                "SELECT COUNT(*) n FROM antrean WHERE idPoli=? AND tanggal=CURDATE() AND status='Menunggu' AND urutan<?",
                $x["idPoli"],
                $x["urutan"]
            )["n"];
            echo "<section><h2>" .
                e($x["namaPoli"]) .
                "</h2><div class=no>{$x["nomorAntrean"]}</div><p>Status: {$x["status"]}<br>Sedang dilayani: " .
                ($now["n"] ?? "-") .
                "<br>Menunggu di depan Anda: $d<br>Estimasi: " .
                $d * 10 .
                " menit</p>" .
                ($x["status"] == "Menunggu"
                    ? form(
                        "batal",
                        "Batalkan Antrean",
                        ["id" => $x["idAntrean"]],
                        "<label class=cek><input type=checkbox required>Ya, saya yakin</label>"
                    )
                    : "") .
                "</section>";
        }
        echo "<h2>Notifikasi</h2>" .
            tabel(
                ["Waktu", "Pesan"],
                array_map(
                    fn($n) => [$n["waktuKirim"], e($n["pesan"])],
                    q(
                        "SELECT n.* FROM notifikasi n JOIN antrean a USING(idAntrean) WHERE idPasien=? ORDER BY idNotifikasi DESC LIMIT 5",
                        $user["idPengguna"]
                    )
                )
            );
        break;
    case "riwayat":
    case "laporan":
        $dari = $_GET["dari"] ?? date("Y-m-01");
        $ke = $_GET["ke"] ?? today();
        $poli = (int) ($_GET["poli"] ?? 0);
        $w = "1";
        $p = [];
        if ($halaman == "riwayat") {
            $w = "idPasien=?";
            $p = [$user["idPengguna"]];
        } else {
            echo "<form><input type=hidden name=h value=laporan>" .
                in("dari", "Dari", $dari, "date") .
                in("ke", "Sampai", $ke, "date") .
                pilih(
                    "poli",
                    "Poli",
                    array_merge([["idPoli" => 0, "namaPoli" => "Semua"]], q("SELECT * FROM poli")),
                    "idPoli",
                    "namaPoli",
                    $poli
                ) .
                "<button>Tampilkan</button></form>";
            if ($dari > $ke) {
                echo "<p class=msg>Rentang tanggal tidak valid</p>";
                break;
            }
            $w = "tanggal BETWEEN ? AND ? AND (?=0 OR a.idPoli=?)";
            $p = [$dari, $ke, $poli, $poli];
        }
        echo tabel(
            ["Tanggal", "Poli", "Nomor", "Status", "Detail"],
            array_map(
                fn($x) => [
                    $x["tanggal"],
                    e($x["namaPoli"]),
                    $x["nomorAntrean"],
                    $x["status"],
                    "<details><summary>Lihat</summary>Dokter: " .
                    e($x["namaDokter"] ?? "-") .
                    "<br>Daftar: {$x["waktuDaftar"]}<br>Dipanggil: " .
                    ($x["waktuPanggil"] ?? "-") .
                    "</details>",
                ],
                q(
                    "SELECT a.*,namaPoli,namaDokter FROM antrean a JOIN poli USING(idPoli) LEFT JOIN jadwaldokter j USING(idJadwal) LEFT JOIN dokter d USING(idDokter) WHERE $w ORDER BY tanggal DESC,urutan",
                    ...$p
                )
            )
        );
        break;
    case "loket":
        $j = jadwal("j.hari='" . hari() . "'");
        if ($j) {
            echo "<h2>Pasien walk-in</h2>" .
                form(
                    "walkin",
                    "Tambah",
                    [],
                    in("nama", "Nama pasien") . pilih("jadwal", "Jadwal", $j, "idJadwal", "label")
                );
        }
        foreach (q("SELECT * FROM poli") as $p) {
            echo "<h2>" .
                e($p["namaPoli"]) .
                "</h2>" .
                form("panggil", "Panggil Berikutnya", ["id" => $p["idPoli"]]);
            echo tabel(
                ["Nomor", "Pasien", "Status", "Aksi"],
                array_map(function ($x) {
                    $i = ["id" => $x["idAntrean"]];
                    $b = match ($x["status"]) {
                        "Menunggu" => form("naik", "Naikkan", $i) . form("batal", "Batalkan", $i),
                        "Dipanggil" => form("selesai", "Selesai", $i) .
                            form("ulang", "Panggil Ulang", $i) .
                            form("lewati", "Lewati", $i),
                        "Terlewat" => form("ulang", "Panggil Ulang", $i),
                        default => "",
                    };
                    return [
                        $x["nomorAntrean"],
                        e($x["nama"] ?? $x["namaWalkin"]),
                        $x["status"],
                        $b,
                    ];
                }, q(
                    "SELECT a.*,g.nama FROM antrean a LEFT JOIN pengguna g ON g.idPengguna=a.idPasien WHERE idPoli=? AND tanggal=CURDATE() ORDER BY urutan",
                    $p["idPoli"]
                ))
            );
        }
        break;
    case "dashboard":
        $s = one(
            "SELECT COUNT(*) total,COALESCE(SUM(status IN('Menunggu','Dipanggil')),0) aktif,COALESCE(ROUND(AVG(TIMESTAMPDIFF(MINUTE,waktuDaftar,waktuPanggil))),0) rata FROM antrean WHERE tanggal=CURDATE()"
        );
        foreach (
            [
                "total" => "Jumlah antrean",
                "aktif" => "Antrean aktif",
                "rata" => "Rata-rata tunggu (menit)",
            ]
            as $k => $l
        ) {
            echo "<section><div class=no>{$s[$k]}</div>$l</section>";
        }
        break;
    case "poli":
        $x = one("SELECT * FROM poli WHERE idPoli=?", $edit);
        echo form(
            "poli",
            "Simpan",
            ["id" => $edit],
            in("nama", "Nama poli", $x["namaPoli"] ?? "") .
                in("kode", "Kode poli", $x["kodePoli"] ?? "")
        );
        echo tabel(
            ["Kode", "Nama", "", ""],
            array_map(
                fn($r) => [
                    e($r["kodePoli"]),
                    e($r["namaPoli"]),
                    $tombolUbah($r["idPoli"]),
                    $tombolHapus("poli", $r["idPoli"]),
                ],
                q("SELECT * FROM poli")
            )
        );
        break;
    case "dokter":
        $ej = (int) ($_GET["ej"] ?? 0);
        $x = one("SELECT * FROM dokter WHERE idDokter=?", $edit);
        $y = one("SELECT * FROM jadwaldokter WHERE idJadwal=?", $ej);
        $D = q("SELECT * FROM dokter");
        echo form(
            "dokter",
            "Simpan Dokter",
            ["id" => $edit],
            in("nama", "Nama dokter", $x["namaDokter"] ?? "") .
                in("spes", "Spesialisasi", $x["spesialisasi"] ?? "")
        );
        echo tabel(
            ["Nama", "Spesialisasi", "", ""],
            array_map(
                fn($r) => [
                    e($r["namaDokter"]),
                    e($r["spesialisasi"]),
                    $tombolUbah($r["idDokter"]),
                    $tombolHapus("dokter", $r["idDokter"]),
                ],
                $D
            )
        );
        echo "<h2>Jadwal & kuota</h2>" .
            form(
                "jadwal",
                "Simpan Jadwal",
                ["id" => $ej],
                pilih(
                    "poli",
                    "Poli",
                    q("SELECT * FROM poli"),
                    "idPoli",
                    "namaPoli",
                    $y["idPoli"] ?? ""
                ) .
                    pilih("dokter", "Dokter", $D, "idDokter", "namaDokter", $y["idDokter"] ?? "") .
                    pilih(
                        "hari",
                        "Hari",
                        array_map(fn($d) => ["h" => $d], [
                            "Senin",
                            "Selasa",
                            "Rabu",
                            "Kamis",
                            "Jumat",
                            "Sabtu",
                            "Minggu",
                        ]),
                        "h",
                        "h",
                        $y["hari"] ?? ""
                    ) .
                    in("mulai", "Mulai", $y["jamMulai"] ?? "", "time") .
                    in("akhir", "Selesai", $y["jamSelesai"] ?? "", "time") .
                    in("kuota", "Kuota", $y["kuota"] ?? 20, "number")
            );
        echo tabel(
            ["Jadwal", "Jam", "Kuota", "", ""],
            array_map(
                fn($r) => [
                    e($r["label"]),
                    substr($r["jamMulai"], 0, 5) . "-" . substr($r["jamSelesai"], 0, 5),
                    $r["kuota"],
                    "<a href='?h=dokter&ej={$r["idJadwal"]}'>Ubah</a>",
                    $tombolHapus("jadwal", $r["idJadwal"]),
                ],
                jadwal()
            )
        );
        break;
    case "petugas":
        $sql = "SELECT * FROM pengguna JOIN petugas USING(idPengguna)";
        $x = one("$sql WHERE idPengguna=?", $edit);
        echo form(
            "petugas",
            "Simpan",
            ["id" => $edit],
            in("pegawai", "ID pegawai", $x["idPegawai"] ?? "") .
                in("nama", "Nama", $x["nama"] ?? "") .
                in("email", "E-mail", $x["email"] ?? "", "email") .
                in("telp", "Nomor telepon", $x["noTelepon"] ?? "") .
                ($edit ? "" : in("sandi", "Kata sandi", "", "password"))
        );
        echo tabel(
            ["ID", "Nama", "E-mail", "", ""],
            array_map(
                fn($r) => [
                    e($r["idPegawai"]),
                    e($r["nama"]),
                    e($r["email"]),
                    $tombolUbah($r["idPengguna"]),
                    $tombolHapus("petugas", $r["idPengguna"]),
                ],
                q($sql)
            )
        );
        break;
}
