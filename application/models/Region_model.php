<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Region_model - simpan di application/models/Region_model.php
 */
class Region_model extends CI_Model {

    public function provinces()
    {
        return $this->db->order_by('name', 'ASC')->get('provinces')->result_array();
    }

    public function regencies($province_id)
    {
        return $this->db->where('province_id', (int) $province_id)
                        ->order_by('name', 'ASC')
                        ->get('regencies')->result_array();
    }

    public function districts($regency_id)
    {
        return $this->db->where('regency_id', (int) $regency_id)
                        ->order_by('name', 'ASC')
                        ->get('districts')->result_array();
    }

    /**
     * Satu kecamatan lengkap dengan kabupaten dan provinsinya.
     * Dipakai untuk memvalidasi id yang datang dari cookie atau form -
     * sekaligus jadi bukti bahwa kecamatan itu memang ada.
     */
    public function district_full($district_id)
    {
        $row = $this->db
            ->select('d.id AS district_id, d.name AS district_name,
                      r.id AS regency_id,  r.name AS regency_name,
                      p.id AS province_id, p.name AS province_name', FALSE)
            ->from('districts d')
            ->join('regencies r', 'r.id = d.regency_id')
            ->join('provinces p', 'p.id = r.province_id')
            ->where('d.id', (int) $district_id)
            ->get()->row_array();

        return $row ?: NULL;
    }

    /** Cari kecamatan lintas wilayah, untuk kolom pencarian cepat di modal. */
    public function search_districts($q, $limit = 15)
    {
        return $this->db
            ->select('d.id, d.name AS district_name, r.name AS regency_name, p.name AS province_name', FALSE)
            ->from('districts d')
            ->join('regencies r', 'r.id = d.regency_id')
            ->join('provinces p', 'p.id = r.province_id')
            ->group_start()->like('d.name', $q)->or_like('r.name', $q)->group_end()
            ->order_by('d.name', 'ASC')
            ->limit((int) $limit)
            ->get()->result_array();
    }

    /* =====================================================================
       PENCOCOKAN NAMA WILAYAH DARI PETA

       OpenStreetMap mengembalikan nama, bukan id. Nama itu ditulis berbeda-
       beda: "Kota Batam" vs "Batam", "Kecamatan Lubuk Baja" vs "Lubuk Baja",
       "KAB. BINTAN". Fungsi di bawah menyamakan bentuknya dulu, baru
       dicocokkan ke daftar wilayah yang ada di database.
       ===================================================================== */

    /**
     * Samakan bentuk nama supaya bisa dibandingkan.
     * "KAB. Bintan" dan "Kabupaten  Bintan" sama-sama menjadi "bintan".
     */
    protected function samakan($nama)
    {
        $n = strtolower(trim((string) $nama));

        // Awalan jenis wilayah dibuang - OSM dan database tidak selalu sepakat
        // memakainya, dan yang membedakan wilayah adalah nama setelahnya.
        $n = preg_replace('/^(kabupaten administrasi|kota administrasi|kabupaten|kota|kab\.?|kec\.?|kecamatan|distrik|daerah)\s+/u', '', $n);

        // Tanda baca dan spasi ganda dibuang: "Batu  Aji," -> "batu aji"
        $n = preg_replace('/[^a-z0-9\s]/u', ' ', $n);
        $n = trim(preg_replace('/\s+/u', ' ', $n));

        /* Provinsi yang punya beberapa nama resmi/lama: data Kemendagri
           "Daerah Khusus Ibukota Jakarta", OSM kini "Daerah Khusus Jakarta",
           data lama "DKI Jakarta" - semuanya provinsi yang sama. */
        $sama = array(
            'khusus ibukota jakarta' => 'jakarta', 'khusus ibu kota jakarta' => 'jakarta', 'khusus jakarta' => 'jakarta', 'dki jakarta' => 'jakarta',
            'istimewa yogyakarta' => 'yogyakarta', 'di yogyakarta' => 'yogyakarta',
            'nanggroe aceh darussalam' => 'aceh',
        );
        return isset($sama[$n]) ? $sama[$n] : $n;
    }

    /** Kode ISO 3166-2 provinsi ("ID-JK") -> kode wilayah Kemendagri ("31"). */
    const ISO_PROVINSI = array(
        'AC' => '11', 'SU' => '12', 'SB' => '13', 'RI' => '14', 'JA' => '15', 'SS' => '16',
        'BE' => '17', 'LA' => '18', 'BB' => '19', 'KR' => '21', 'JK' => '31', 'JB' => '32',
        'JT' => '33', 'YO' => '34', 'JI' => '35', 'BT' => '36', 'BA' => '51', 'NB' => '52',
        'NT' => '53', 'KB' => '61', 'KT' => '62', 'KS' => '63', 'KI' => '64', 'KU' => '65',
        'SA' => '71', 'ST' => '72', 'SN' => '73', 'SG' => '74', 'GO' => '75', 'SR' => '76',
        'MA' => '81', 'MU' => '82', 'PA' => '91', 'PB' => '92', 'PS' => '93', 'PT' => '94',
        'PE' => '95', 'PD' => '96',
    );

    protected function provinsi_dari_iso($iso)
    {
        if ( ! preg_match('/^ID-([A-Z]{2})$/', strtoupper(trim((string) $iso)), $m)
            || ! isset(self::ISO_PROVINSI[$m[1]])
            || ! $this->db->field_exists('code', 'provinces')) {
            return NULL;
        }
        return $this->db->where('code', self::ISO_PROVINSI[$m[1]])->get('provinces')->row_array() ?: NULL;
    }

    /** Kota yang memuat kecamatan bernama sama persis - hanya kalau kotanya tunggal. */
    protected function kota_dari_kecamatan(array $kota, array $kecamatan)
    {
        if ( ! $kota || ! $kecamatan) {
            return NULL;
        }
        $per_id = array_column($kota, NULL, 'id');
        $semua  = $this->db->select('id, regency_id, name')
            ->where_in('regency_id', array_keys($per_id))->get('districts')->result_array();

        foreach ($kecamatan as $k) {
            $k = str_replace(' ', '', $this->samakan($k));
            if ($k === '') {
                continue;
            }
            $kena = array();
            foreach ($semua as $d) {
                if (str_replace(' ', '', $this->samakan($d['name'])) === $k) {
                    $kena[(int) $d['regency_id']] = TRUE;
                }
            }
            if (count($kena) === 1) {
                return $per_id[key($kena)];
            }
        }
        return NULL;
    }

    /** Kota/kabupaten yang namanya cocok di seluruh Indonesia - hanya kalau hasilnya tunggal. */
    protected function kota_se_indonesia(array $kandidat)
    {
        $semua = $this->db->select('id, province_id, name')->get('regencies')->result_array();
        foreach ($kandidat as $k) {
            $k = $this->samakan($k);
            if ($k === '') {
                continue;
            }
            $kena = array();
            foreach ($semua as $b) {
                if ($this->samakan($b['name']) === $k) {
                    $kena[] = $b;
                }
            }
            // Nama kembar (mis. "Kota Bogor" & "Kabupaten Bogor" sama-sama
            // "bogor") masih aman kalau provinsinya sama.
            if ($kena && count(array_unique(array_column($kena, 'province_id'))) === 1) {
                return $kena[0];
            }
        }
        return NULL;
    }

    /** Cari satu baris yang namanya cocok, dari daftar kandidat. */
    protected function cari_cocok(array $baris, array $kandidat, $longgar = TRUE)
    {
        $rapi = array();
        foreach ($baris as $b) {
            $rapi[$this->samakan($b['name'])] = $b;
        }

        // Tahap 1: sama persis setelah disamakan bentuknya.
        foreach ($kandidat as $k) {
            $k = $this->samakan($k);
            if ($k !== '' && isset($rapi[$k])) {
                return $rapi[$k];
            }
        }

        /* Tahap 1b: sama setelah spasi dibuang - data Kemendagri menulis
           "Pal Merah", OSM "Palmerah"; "Tanjung Pinang" vs "Tanjungpinang". */
        $rapat = array();
        foreach ($rapi as $nama => $b) {
            $rapat[str_replace(' ', '', $nama)] = $b;
        }
        foreach ($kandidat as $k) {
            $k = str_replace(' ', '', $this->samakan($k));
            if ($k !== '' && isset($rapat[$k])) {
                return $rapat[$k];
            }
        }

        if ( ! $longgar) {
            return NULL;
        }

        /* Tahap 2: salah satu memuat yang lain - untuk kasus seperti
           "Batam Kota" (OSM) vs "Batamkota", atau nama OSM yang membawa
           embel-embel tambahan. Dibatasi minimal 4 huruf supaya potongan
           pendek seperti "kota" tidak cocok ke mana-mana. */
        foreach ($kandidat as $k) {
            $k = $this->samakan($k);
            if (strlen($k) < 4) {
                continue;
            }
            foreach ($rapi as $nama => $b) {
                if (strlen($nama) >= 4 && (strpos($nama, $k) !== FALSE || strpos($k, $nama) !== FALSE)) {
                    return $b;
                }
            }
        }

        return NULL;
    }

    /**
     * Cocokkan nama-nama dari peta ke id wilayah di database.
     *
     * Tiap tingkat menerima BEBERAPA kandidat, karena OSM menaruh kecamatan
     * di kolom yang berbeda-beda tergantung daerahnya (city_district,
     * suburb, municipality, village).
     *
     * Pencocokan dilakukan dari atas ke bawah dan dipersempit: kecamatan
     * hanya dicari di dalam kabupaten yang sudah ketemu. Tanpa itu,
     * kecamatan bernama sama di dua kabupaten bisa tertukar.
     *
     * @return array selengkap yang bisa ditemukan; kunci yang gagal bernilai NULL
     */
    public function cocokkan(array $provinsi, array $kabupaten, array $kecamatan, $iso = '')
    {
        $out = array(
            'province_id' => NULL, 'province_name' => NULL,
            'regency_id'  => NULL, 'regency_name'  => NULL,
            'district_id' => NULL, 'district_name' => NULL,
        );

        /* Urutan: kode ISO provinsi (paling pasti, tidak bergantung ejaan),
           lalu nama provinsi. Kalau keduanya gagal - mis. OSM mengganti nama
           resmi provinsi lagi - kota/kabupatennya dicari di seluruh
           Indonesia, dan provinsinya diambil dari kota itu. */
        /* Nama pulau ("Jawa", "Sumatera") dari kolom region OSM bukan
           provinsi - dibuang supaya tidak nyasar ke "Jawa Barat" lewat
           pencocokan "memuat". Untuk JS lama yang masih mengirimnya. */
        $pulau = array('jawa', 'sumatera', 'sumatra', 'kalimantan', 'sulawesi', 'nusa tenggara', 'kepulauan nusa tenggara');
        $provinsi = array_values(array_filter($provinsi, function ($x) use ($pulau) {
            return ! in_array($this->samakan($x), $pulau, TRUE);
        }));

        $p = $this->provinsi_dari_iso($iso);
        if ( ! $p) {
            $p = $this->cari_cocok($this->provinces(), $provinsi);
        }
        $r = NULL;
        if ( ! $p) {
            $r = $this->kota_se_indonesia($kabupaten);
            if ($r) {
                $p = $this->db->where('id', (int) $r['province_id'])->get('provinces')->row_array();
            }
        }
        if ( ! $p) {
            return $out;
        }
        $out['province_id']   = (int) $p['id'];
        $out['province_name'] = $p['name'];

        /* Kota/kabupaten, dari yang paling pasti:
           1. nama kota dari peta sama persis dengan daftar;
           2. kecamatannya hanya ada di SATU kota dalam provinsi ini -
              di Jakarta, OSM sering mengirim "Jakarta" saja sebagai kota,
              padahal kecamatannya (mis. "Makasar") jelas di Jakarta Timur;
           3. pencocokan longgar ("memuat"), tanpa kandidat yang isinya
              hanya nama provinsi - "Jakarta" memuat semua "Jakarta ...". */
        if ( ! $r) {
            $kota = $this->regencies($p['id']);
            $r = $this->cari_cocok($kota, $kabupaten, FALSE)
                ?: $this->kota_dari_kecamatan($kota, $kecamatan);
            if ( ! $r) {
                $nama_prov = $this->samakan($p['name']);
                $r = $this->cari_cocok($kota, array_values(array_filter($kabupaten, function ($x) use ($nama_prov) {
                    return $this->samakan($x) !== $nama_prov;
                })));
            }
        }
        if ( ! $r) {
            return $out;
        }
        $out['regency_id']   = (int) $r['id'];
        $out['regency_name'] = $r['name'];

        $d = $this->cari_cocok($this->districts($r['id']), $kecamatan);
        if ($d) {
            $out['district_id']   = (int) $d['id'];
            $out['district_name'] = $d['name'];
        }

        return $out;
    }
}
