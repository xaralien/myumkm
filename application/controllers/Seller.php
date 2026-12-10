<?php
defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Seller - penjual mengelola produk tokonya sendiri.
 * Simpan di: application/controllers/Seller.php
 *
 *   GET  seller                    daftar produk
 *   GET  seller/form/{id}          form produk
 *   POST seller/save
 *   POST seller/toggle/{id}
 *   GET  seller/orders             pesanan masuk
 *
 * ATURAN PENTING: setiap query DIBATASI store_id milik penjual yang login.
 * Tanpa itu, mengganti angka di URL cukup untuk mengubah produk toko lain.
 */
class Seller extends Seller_Controller
{
    public function __construct()
    {
        parent::__construct();
        // Seller_Controller tidak memuat model ini; dibutuhkan untuk daftar
        // kategori dan verifikasi category_id saat menyimpan.
        $this->load->model('product_model');
        $this->load->model('chat_model');
        $this->load->model('order_model');
    }

    const PER_HAL = 15;
    const UNDO_DETIK = 900;  // 15 menit
    const SAPU_JEDA = 300;  // 5 menit

    /**
     * Daftar produk: cari + urutkan + paginasi, semuanya di SERVER.
     *
     * Bukan DataTables. Alasannya bukan soal selera:
     *   - Desain tabelnya memakai CSS Grid, sedangkan DataTables menuntut
     *     elemen <table> sungguhan.
     *   - Sortir sisi-klien mengurutkan "Rp 250.000" sebagai TEKS, jadi
     *     Rp 90.000 dianggap lebih besar dari Rp 250.000.
     *   - Pencarian & paginasi server-side sudah dipakai di katalog, jadi
     *     ini sekalian konsisten dan tetap ringan saat produk bertambah.
     *
     * Sortir dan halaman lewat tautan biasa - tanpa JavaScript sama sekali,
     * dan hasilnya bisa di-bookmark maupun dibagikan.
     */
    public function index()
    {
        $cari = trim((string) $this->input->get('q', TRUE));
        $urut = (string) $this->input->get('sort', TRUE);
        $arah = strtoupper((string) $this->input->get('dir', TRUE)) === 'ASC' ? 'ASC' : 'DESC';

        /* Daftar putih kolom. Input pengguna TIDAK PERNAH masuk langsung ke
           ORDER BY - query builder CodeIgniter tidak melindungi bagian itu,
           dan di situlah celah SQL injection yang paling sering terlewat. */
        $kolom = array(
            'baru' => 'products.id',
            'nama' => 'products.name',
            'kategori' => 'categories.name',
            'harga' => 'products.price',
            'status' => 'products.is_active',
        );
        if (!isset($kolom[$urut])) {
            $urut = 'baru';
        }

        // Syarat dipakai DUA kali (hitung total & ambil isi halaman).
        // Ditulis sebagai closure supaya tidak mungkin berbeda - kalau
        // berbeda, paginasi salah dan halaman terakhir bisa kosong.
        $syarat = function () use ($cari) {
            $this
                ->db
                ->from('products')
                ->join('categories', 'categories.id = products.category_id', 'left')
                ->where('products.store_id', (int) $this->store['id']);

            if ($cari !== '') {
                /* group_start() penting: tanpa ini OR bocor keluar dan
                   mengabaikan syarat store_id - penjual jadi bisa melihat
                   produk toko lain yang namanya mirip. */
                $this
                    ->db
                    ->group_start()
                    ->like('products.name', $cari)
                    ->or_like('products.description', $cari)
                    ->or_like('categories.name', $cari)
                    ->or_like('products.price', $cari)
                    ->group_end();
            }
        };

        $syarat();
        $total = (int) $this->db->count_all_results();
        $hal = max(1, (int) ceil($total / self::PER_HAL));

        $page = (int) $this->input->get('page');
        if ($page < 1) {
            $page = 1;
        }
        if ($page > $hal) {
            $page = $hal;
        }  // ?page=999 -> halaman terakhir
        $offset = ($page - 1) * self::PER_HAL;

        $syarat();
        $products = $this
            ->db
            ->select('products.*, categories.name AS category_name')
            ->order_by($kolom[$urut], $arah)
            ->order_by('products.id', 'DESC')  // pemutus seri, urutan stabil
            ->limit(self::PER_HAL, $offset)
            ->get()
            ->result_array();

        $this->load->library('pengaturan_lib');
        $ambang = (int) $this->pengaturan_lib->get('stok_menipis');

        $data = array(
            'ambang_stok' => $ambang,
            'stok_tipis'  => $this->db->select('id, name, stock')
                ->where('store_id', (int) $this->store['id'])
                ->where('stock IS NOT NULL', NULL, FALSE)
                ->where('stock <=', $ambang)
                ->where('is_active', 1)
                ->order_by('stock', 'ASC')->limit(20)
                ->get('products')->result_array(),
            'products' => $products,
            'cari' => $cari,
            'urut' => $urut,
            'arah' => $arah,
            'total' => $total,
            'page' => $page,
            'halaman' => $hal,
            'dari' => $total ? $offset + 1 : 0,
            'sampai' => min($offset + self::PER_HAL, $total),
        );
        $this->render('seller/v_products', $data);
    }

    public function form($id = NULL)
    {
        $data = array(
            'product' => NULL,
            'variants' => array(),
            'addons' => array(),
            'grosir' => array(),
            'categories' => $this->product_model->categories_simple(),
            'ai_aktif' => $this->ai_aktif(),
            'ai_kuota' => $this->ai_aktif() ? $this->ai_lib->kuota() : NULL,
        );

        if ($id) {
            $data['product'] = $this->milik($id);
            $data['variants'] = $this
                ->db
                ->where('product_id', (int) $id)
                ->order_by('sort_order', 'ASC')
                ->get('product_variants')
                ->result_array();
            $data['addons'] = $this
                ->db
                ->where('product_id', (int) $id)
                ->order_by('sort_order', 'ASC')
                ->get('product_addons')
                ->result_array();
            $tiers = $this->product_model->tiers_by_products(array($id));
            $data['grosir'] = isset($tiers[(int) $id]) ? $tiers[(int) $id] : array();
        }
        $this->render('seller/v_product_form', $data);
    }

    /**
     * Kolom produk dari kartu tambahan formulir (label UMKM, dll). Kolom
     * yang belum ada di database (migrasinya belum dijalankan) dilewati,
     * supaya menyimpan produk tidak gagal karena "Unknown column".
     */
    protected function data_tambahan_produk()
    {
        $teks = function ($k, $maks) {
            $v = trim((string) $this->input->post($k, TRUE));
            return $v === '' ? NULL : mb_substr($v, 0, $maks);
        };
        $kuota = trim((string) $this->input->post('po_kuota_harian'));
        $dp    = (int) $this->input->post('po_dp_persen');
        $d = array(
            'buatan_tangan' => $this->input->post('buatan_tangan') ? 1 : 0,
            'bahan_lokal'   => $this->input->post('bahan_lokal') ? 1 : 0,
            'halal_no'      => $teks('halal_no', 60),
            'pirt_no'       => $teks('pirt_no', 60),

            'is_preorder'     => $this->input->post('is_preorder') ? 1 : 0,
            'po_hari'         => max(1, min(60, (int) $this->input->post('po_hari') ?: 3)),
            'po_kuota_harian' => $kuota === '' ? NULL : max(1, min(9999, (int) $kuota)),
            // Hanya pilihan yang ada di formulir - DP 100% bukan DP.
            'po_dp_persen'    => in_array($dp, array(0, 30, 50, 70), TRUE) ? $dp : 0,

            'is_custom'  => $this->input->post('is_custom') ? 1 : 0,
            'pertanyaan' => ($tanya = $this->pertanyaan_post()) ? json_encode($tanya, JSON_UNESCAPED_UNICODE) : NULL,
        );

        $ada = $this->db->list_fields('products');
        return array_intersect_key($d, array_flip($ada));
    }

    /** Pertanyaan produk custom: satu per baris, tanpa duplikat, maks 5 x 80 huruf. */
    protected function pertanyaan_post()
    {
        $out = array();
        foreach (preg_split('/\R/u', (string) $this->input->post('pertanyaan', TRUE)) as $b) {
            $b = trim(preg_replace('/\s+/u', ' ', $b));
            if ($b !== '' && ! in_array($b, $out, TRUE)) {
                $out[] = mb_substr($b, 0, 80);
            }
        }
        return array_slice($out, 0, 5);
    }

    /** WAJIB public - callback form_validation. Toggle custom tanpa pertanyaan ditolak. */
    public function cek_pertanyaan($str)
    {
        if ($this->input->post('is_custom') && ! $this->pertanyaan_post()) {
            $this->form_validation->set_message('cek_pertanyaan', 'Produk custom perlu minimal satu pertanyaan untuk pembeli.');
            return FALSE;
        }
        return TRUE;
    }

    /**
     * Harga grosir: baris "mulai jumlah" + "harga per pcs". Baris yang tidak
     * masuk akal (harga tidak lebih murah, jumlah < 2) dibuang diam-diam
     * dan penjual diberi tahu lewat pesan.
     */
    protected function simpan_grosir($product_id, $harga_normal)
    {
        if ( ! $this->db->table_exists('product_tiers')) {
            return;
        }
        $min   = (array) $this->input->post('grosir_min');
        $harga = (array) $this->input->post('grosir_harga');

        $baris = array();
        $buang = 0;
        foreach ($min as $i => $m) {
            $m = (int) $m;
            $h = (int) preg_replace('/[^0-9]/', '', isset($harga[$i]) ? $harga[$i] : '');
            if ($m === 0 && $h === 0) {
                continue;   // baris kosong
            }
            if ($m < 2 || $h <= 0 || $h >= $harga_normal || isset($baris[$m])) {
                $buang++;
                continue;
            }
            $baris[$m] = $h;
        }
        ksort($baris);

        $this->db->where('product_id', (int) $product_id)->delete('product_tiers');
        foreach ($baris as $m => $h) {
            $this->db->insert('product_tiers', array('product_id' => (int) $product_id, 'min_qty' => $m, 'harga' => $h));
        }

        if ($buang) {
            $this->session->set_flashdata('info', $buang . ' baris harga grosir diabaikan: jumlah minimal 2 '
                . 'dan harganya harus lebih murah dari harga normal.');
        }
    }

    protected function ai_aktif()
    {
        $this->load->library('ai_lib');
        return $this->ai_lib->aktif();
    }

    public function save()
    {
        $id = (int) $this->input->post('id');

        /* Kolom harga dikirim sebagai teks berformat ("285.000") karena
           <input type="number"> tidak bisa menampilkan titik ribuan.
           Dibersihkan di sini, SEBELUM form_validation berjalan - kalau
           tidak, aturan 'integer' akan menolak "285.000".

           Dibersihkan di server, bukan hanya di JavaScript, supaya tetap
           benar walau JS gagal dimuat. */
        $this->bersihkan_angka_post();

        $this->form_validation->set_rules('name', 'Nama produk', 'required|trim|max_length[150]');
        $this->form_validation->set_rules('price', 'Harga', 'required|integer|greater_than[0]');
        $this->form_validation->set_rules('category_id', 'Kategori', 'required|integer');
        /* Batas dinaikkan karena isinya kini HTML - tag pembungkus ikut
           terhitung. Isi teksnya sendiri tetap dibatasi html_aman(). */
        $this->form_validation->set_rules('description', 'Deskripsi', 'trim|max_length[8000]');
        $this->form_validation->set_rules('stock', 'Stok', 'trim|integer|greater_than_equal_to[0]|less_than_equal_to[99999]');
        $this->form_validation->set_rules('pertanyaan', 'Pertanyaan', 'callback_cek_pertanyaan');
        $this->form_validation->set_message('greater_than', '{field} harus lebih dari 0.');
        $this->form_validation->set_error_delimiters('<p class="field-error">', '</p>');

        if ($this->form_validation->run() === FALSE) {
            return $this->form($id ?: NULL);
        }

        // id kategori dari form bisa disunting - verifikasi ke database.
        if (!$this->product_model->category_exists($this->input->post('category_id'))) {
            $this->session->set_flashdata('error', 'Kategori tidak valid.');
            return $this->form($id ?: NULL);
        }

        $lama = $id ? $this->milik($id) : NULL;

        $gambar = $this->unggah_gambar($lama ? $lama['image'] : NULL);

        if ($gambar === FALSE) {
            return $this->form($id ?: NULL);  // pesan sudah di-flashdata
        }

        $data = array(
            'store_id' => (int) $this->store['id'],
            'name' => $this->input->post('name', TRUE),
            'slug' => $this->slug_unik($this->input->post('name', TRUE), $id),
            'category_id' => (int) $this->input->post('category_id'),
            /* Diambil MENTAH (FALSE), bukan lewat penyaring XSS bawaan CI:
               penyaring itu merusak HTML yang sah - tanda kutip di atribut
               dipotong dan sebagian tag diacak. Penyaringan dilakukan
               html_aman(), yang hanya meloloskan tag & atribut dari daftar
               izin dan membuang sisanya. */
            'description' => html_aman($this->input->post('description', FALSE)) ?: NULL,

            /* Kosong = NULL = tidak dibatasi. Dibedakan dari 0, yang berarti
               stoknya memang habis - '' dan '0' terlihat mirip di formulir
               tapi artinya berlawanan. */
            'stock'       => ($this->input->post('stock') === '' || $this->input->post('stock') === NULL)
                                ? NULL : (int) $this->input->post('stock'),
            'price' => (int) $this->input->post('price'),
            'image' => $gambar,
        );
        $data = array_merge($data, $this->data_tambahan_produk());

        if ($id) {
            $this
                ->db
                ->where('id', $id)
                ->where('store_id', (int) $this->store['id'])  // sabuk pengaman kedua
                ->update('products', $data);
        } else {
            $this->db->insert('products', $data);
            $id = (int) $this->db->insert_id();
        }

        $this->simpan_varian($id);
        $this->simpan_addons($id);
        $this->simpan_grosir($id, (int) $this->input->post('price'));

        $this->session->set_flashdata('sukses', 'Produk tersimpan.');
        return redirect('seller');
    }

    /**
     * Buat deskripsi produk dengan AI.  POST seller/deskripsi
     *
     * Endpoint di server, bukan panggilan langsung dari JavaScript, supaya
     * kunci API tidak pernah sampai ke browser.
     */
    public function deskripsi()
    {
        $this->load->library('ai_lib');
        $this->load->model('product_model');

        $nama = trim((string) $this->input->post('name', TRUE));

        // Nama kategori diambil dari database berdasarkan id, bukan dari
        // teks kiriman browser - supaya isi prompt tidak bisa disetir.
        $kategori = '';
        $kat_id = (int) $this->input->post('category_id');
        if ($kat_id) {
            $row = $this
                ->db
                ->select('name')
                ->where('id', $kat_id)
                ->get('categories')
                ->row_array();
            $kategori = $row ? $row['name'] : '';
        }

        /* Sumber foto ada dua, dan urutannya penting:

           1. Berkas yang BARU dipilih di formulir - belum tersimpan di
              server, jadi harus dikirim browser bersama permintaan ini.
              Ini kasus paling umum: penjual menambah produk baru.
           2. Foto produk yang sudah tersimpan, kalau sedang mengubah
              produk lama dan tidak mengganti fotonya. */
        $gambar = NULL;
        $sementara = NULL;

        if (
            isset($_FILES['gambar']) &&
            $_FILES['gambar']['error'] === UPLOAD_ERR_OK &&
            is_uploaded_file($_FILES['gambar']['tmp_name'])
        ) {
            // Dibaca langsung dari berkas sementara PHP. Tidak disimpan
            // ke folder produk - ini cuma bahan lihat, bukan unggahan.
            if (
                @getimagesize($_FILES['gambar']['tmp_name']) !== FALSE &&
                $_FILES['gambar']['size'] <= 8 * 1024 * 1024
            ) {
                $gambar = $_FILES['gambar']['tmp_name'];
                $sementara = TRUE;
            }
        }

        if ($gambar === NULL) {
            $id = (int) $this->input->post('id');
            if ($id) {
                $p = $this
                    ->db
                    ->select('image')
                    ->where('id', $id)
                    ->where('store_id', (int) $this->store['id'])
                    ->get('products')
                    ->row_array();
                if ($p && $p['image']) {
                    $path = FCPATH . 'upload' . DIRECTORY_SEPARATOR . 'produk'
                        . DIRECTORY_SEPARATOR . basename($p['image']);
                    if (is_file($path)) {
                        $gambar = $path;
                    }
                }
            }
        }

        $hasil = $this->ai_lib->deskripsi_produk(
            $nama,
            $kategori,
            $this->store['name'],
            $gambar
        );

        return $this
            ->output
            ->set_status_header($hasil['ok'] ? 200 : 422)
            ->set_content_type('application/json')
            ->set_output(json_encode(array(
                'ok' => $hasil['ok'],
                'teks' => $hasil['teks'],
                'pesan' => $hasil['pesan'],
                'kuota' => isset($hasil['kuota']) ? $hasil['kuota'] : $this->ai_lib->kuota(),
                'pakai_gambar' => !empty($hasil['pakai_gambar']),
                'csrf_name' => $this->security->get_csrf_token_name(),
                'csrf_hash' => $this->security->get_csrf_hash(),
            )));
    }

    /**
     * Halaman diagnosa: daftar model yang benar-benar bisa dipakai kunci
     * API ini. Groq merotasi model beberapa kali setahun, jadi halaman ini
     * yang menjawab "nama model apa yang harus ditulis di config sekarang".
     *
     * GET seller/ai_models
     */
    public function ai_models()
    {
        $this->load->library('ai_lib');

        if (!$this->ai_lib->aktif()) {
            show_error('Fitur AI belum diaktifkan. Isi kunci API di config/ai.php.', 503);
        }

        if ($this->input->get('reset')) {
            $this->ai_lib->lupakan_model();
            $this->session->set_flashdata('sukses', 'Ingatan model dikosongkan.');
            return redirect('seller/ai_models');
        }

        $hasil = $this->ai_lib->daftar_model();

        $this->config->load('ai', TRUE, TRUE);
        $cfg = $this->config->item('ai', 'ai') ?: array('model' => array(), 'model_vision' => array());

        $data = array(
            'models' => isset($hasil['models']) ? $hasil['models'] : array(),
            'galat' => isset($hasil['error']) ? $hasil['error'] : NULL,
            'dipakai_teks' => (array) $cfg['model'],
            'dipakai_vision' => (array) $cfg['model_vision'],
        );
        $this->render('seller/v_ai_models', $data);
    }

    public function toggle($id)
    {
        $p = $this->milik($id);

        if ( ! $p['is_active'] && ! empty($p['diturunkan_at'])) {
            $this->session->set_flashdata('error', '"' . $p['name'] . '" diturunkan admin (' . $p['diturunkan_alasan']
                . '). Perbaiki produknya, lalu hubungi admin untuk memulihkannya.');
            return redirect('seller');
        }

        // Draf dari unggahan Excel belum punya foto - jangan tayang tanpa foto.
        if ( ! $p['is_active'] && empty($p['image'])) {
            $this->session->set_flashdata('error', 'Tambahkan foto ' . $p['name'] . ' dulu (tekan Ubah), baru bisa ditayangkan.');
            return redirect('seller');
        }
        $this
            ->db
            ->where('id', $p['id'])
            ->where('store_id', (int) $this->store['id'])
            ->update('products', array('is_active' => $p['is_active'] ? 0 : 1));

        $this->session->set_flashdata(
            'sukses',
            $p['is_active'] ? 'Produk disembunyikan.' : 'Produk ditayangkan.'
        );
        return redirect('seller');
    }

    /* ====================================================== PROFIL TOKO ===
     |  GET  seller/profile
     |  POST seller/update_profile
     |
     |  Menggabungkan data dari DUA tabel: nama & password ada di `users`,
     |  sisanya di `stores`. Keduanya disimpan dalam satu transaksi supaya
     |  tidak pernah ada keadaan setengah tersimpan.
     | ==================================================================== */

    public function profile()
    {
        $this->load->model('region_model');

        $data = array(
            'user' => $this
                ->db
                ->where('id', (int) $this->me['id'])
                ->get('users')
                ->row_array(),
            'store' => $this
                ->db
                ->where('id', (int) $this->store['id'])
                ->get('stores')
                ->row_array(),
            'provinces' => $this->region_model->provinces(),
        );
        $this->render('seller/v_profile', $data);
    }

    /** POST seller/ajukan_ulang - toko yang ditolak minta diperiksa lagi. */
    public function ajukan_ulang()
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        $this->load->model('toko_model');
        if ($this->toko_model->ubah_status($this->store['id'], 'menunggu', NULL, 'ditolak')) {
            $this->load->library('notifikasi_lib');
            $this->notifikasi_lib->toko_baru($this->store['id'], TRUE);
            $this->session->set_flashdata('sukses', 'Pengajuan dikirim ulang. Admin akan memeriksanya kembali.');
        } else {
            $this->session->set_flashdata('info', 'Tokomu tidak sedang berstatus ditolak.');
        }
        return redirect('seller/profile');
    }

    public function update_profile()
    {
        $this->load->model('toko_model');
        $this->load->model('region_model');

        // Kolom nominal dikirim berformat "25.000" - dibersihkan SEBELUM
        // validasi, kalau tidak aturan 'integer' menolaknya.
        $this->bersihkan_angka_profil();

        $this->form_validation->set_rules('name', 'Nama pemilik', 'required|trim|max_length[100]');
        $this->form_validation->set_rules('store_name', 'Nama toko', 'required|trim|min_length[3]|max_length[120]|callback_nama_toko_unik');
        $this->form_validation->set_rules('phone', 'No. Telp', 'required|trim|callback_valid_phone');
        $this->form_validation->set_rules('description', 'Deskripsi', 'trim|max_length[1000]');
        $this->form_validation->set_rules('address', 'Alamat', 'required|trim|max_length[255]');
        $this->form_validation->set_rules('district_id', 'Kecamatan', 'required|integer');


        $this->form_validation->set_rules('ongkir_kecamatan', 'Ongkir dalam kecamatan', 'required|integer|greater_than_equal_to[0]');
        $this->form_validation->set_rules('ongkir_kota', 'Ongkir dalam kota', 'trim|integer|greater_than_equal_to[0]');
        $this->form_validation->set_rules('maks_pesanan_harian', 'Maksimal pesanan per hari', 'trim|integer|greater_than_equal_to[1]|less_than_equal_to[999]');
        $this->form_validation->set_rules('ongkir_provinsi', 'Ongkir luar kota', 'trim|integer|greater_than_equal_to[0]');
        $this->form_validation->set_rules('ongkir_luar', 'Ongkir luar provinsi', 'trim|integer|greater_than_equal_to[0]');
        $this->form_validation->set_rules('gratis_ongkir_min', 'Gratis ongkir mulai', 'required|integer|greater_than_equal_to[0]');

        /* Pengganti jam buka, jeda persiapan, dan batas hari pesan - semuanya
           dulu dipakai menghitung jadwal antar di hari yang sama. Pembeli
           marketplace cukup tahu berapa hari sampai pesanannya dikirim. */
        $this->form_validation->set_rules('waktu_proses_hari', 'Waktu proses', 'required|integer|greater_than_equal_to[1]|less_than_equal_to[30]');

        $this->form_validation->set_rules('latitude', 'Titik lokasi', 'trim|callback_valid_koordinat[lat]');
        $this->form_validation->set_rules('longitude', 'Titik lokasi', 'trim|callback_valid_koordinat[lng]');
        $this->form_validation->set_rules('radius_km', 'Jangkauan antar', 'trim|integer|greater_than_equal_to[1]|less_than_equal_to[200]');

        // Password hanya divalidasi kalau memang diisi.
        if ($this->input->post('password', FALSE)) {
            $this->form_validation->set_rules('password_lama', 'Password sekarang', 'required');
            $this->form_validation->set_rules('password', 'Password baru', 'min_length[8]');
            $this->form_validation->set_rules('password2', 'Ulangi password', 'matches[password]');
        }

        $this->form_validation->set_message('greater_than_equal_to', '{field} tidak boleh kurang dari {param}.');
        $this->form_validation->set_message('less_than_equal_to', '{field} tidak boleh lebih dari {param}.');
        $this->form_validation->set_message('matches', 'Ulangi password tidak sama.');
        $this->form_validation->set_message('min_length', '{field} minimal {param} karakter.');
        $this->form_validation->set_error_delimiters('<p class="field-error">', '</p>');

        if ($this->form_validation->run() === FALSE) {
            return $this->profile();
        }

        // Kecamatan diverifikasi ulang - id dari form bisa disunting.
        $wilayah = $this->region_model->district_full($this->input->post('district_id'));
        if (!$wilayah) {
            $this->session->set_flashdata('error', 'Kecamatan tidak valid.');
            return $this->profile();
        }

        $lama = $this->db->where('id', (int) $this->me['id'])->get('users')->row_array();

        // Ganti password: password lama WAJIB benar. Tanpa ini, siapa pun
        // yang sempat memakai komputer penjual bisa mengambil alih akunnya.
        $hash_baru = NULL;
        if ($this->input->post('password', FALSE)) {
            if (!password_verify($this->input->post('password_lama', FALSE), $lama['password_hash'])) {
                $this->session->set_flashdata('error', 'Password sekarang salah.');
                return $this->profile();
            }
            $hash_baru = password_hash($this->input->post('password', FALSE), PASSWORD_DEFAULT);
        }

        $store = $this->db->where('id', (int) $this->store['id'])->get('stores')->row_array();
        $avatar = $this->unggah_avatar($store['avatar']);

        if ($avatar === FALSE) {
            return $this->profile();  // pesan sudah di-flashdata
        }

        /* Jangkauan dipilih lewat saklar per tingkat, bertingkat: tidak
           melayani luar kecamatan berarti tidak melayani yang lebih jauh.
           Tingkat yang tidak dilayani disimpan NULL (bukan 0 - nol artinya
           "gratis ongkir", dan itu beda jauh). Form lama tanpa saklar
           (kolom layani_* tidak terkirim sama sekali) memakai aturan lama:
           tarif kosong = tidak melayani. */
        $ada_saklar = $this->input->post('layani_kota') !== NULL || $this->input->post('layani_provinsi') !== NULL
                   || $this->input->post('layani_luar') !== NULL || $this->input->post('ongkir_kota') !== NULL;
        $tarif = function ($nama) {
            $v = $this->input->post($nama);
            return ($v === '' || $v === NULL) ? 0 : (int) $v;
        };
        $layani_kota = $this->input->post('layani_kota') === '1';
        $layani_prov = $layani_kota && $this->input->post('layani_provinsi') === '1';
        $layani_luar = $layani_prov && $this->input->post('layani_luar') === '1';

        $luar      = $layani_prov ? $tarif('ongkir_provinsi') : NULL;
        $luar_prov = $layani_luar ? $tarif('ongkir_luar') : NULL;
        if ( ! $ada_saklar) {
            $layani_kota = TRUE;
            $v = $this->input->post('ongkir_provinsi'); $luar      = ($v === '' || $v === NULL) ? NULL : (int) $v;
            $v = $this->input->post('ongkir_luar');     $luar_prov = ($v === '' || $v === NULL) ? NULL : (int) $v;
        }
        $maks = (int) $this->input->post('maks_pesanan_harian');

        $this->db->trans_begin();

        $u = array('name' => $this->input->post('name', TRUE));
        if ($hash_baru) {
            $u['password_hash'] = $hash_baru;
        }
        $this->db->where('id', (int) $this->me['id'])->update('users', $u);

        $this->db->where('id', (int) $this->store['id'])->update('stores', array(
            // Spasi ganda dirapikan supaya cocok dengan pengecekan keunikan.
            // Slug SENGAJA tidak diubah: mengganti slug memutus semua
            // tautan produk yang sudah terlanjur dibagikan.
            'name' => $this->toko_model->rapikan($this->input->post('store_name', TRUE)),
            'phone' => $this->normalize_phone($this->input->post('phone', TRUE)),
            'description' => $this->input->post('description', TRUE) ?: NULL,
            'address' => $this->input->post('address', TRUE),
            'avatar' => $avatar,
            'province_id' => (int) $wilayah['province_id'],
            'regency_id' => (int) $wilayah['regency_id'],
            'district_id' => (int) $wilayah['district_id'],
            'ongkir_kecamatan' => (int) $this->input->post('ongkir_kecamatan'),
            'ongkir_kota' => (int) $this->input->post('ongkir_kota'),
            'ongkir_provinsi' => $luar,
            'ongkir_luar'     => $luar_prov,
            'layani_kota'     => $layani_kota ? 1 : 0,
            'maks_pesanan_harian' => $maks > 0 ? $maks : NULL,
            'gratis_ongkir_min' => (int) $this->input->post('gratis_ongkir_min'),
            'waktu_proses_hari' => (int) $this->input->post('waktu_proses_hari'),
            'latitude' => $this->input->post('latitude') ?: NULL,
            'longitude' => $this->input->post('longitude') ?: NULL,
            'radius_km' => $this->input->post('radius_km') ?: NULL,
        ));

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            $this->session->set_flashdata('error', 'Gagal menyimpan profil.');
            return $this->profile();
        }
        $this->db->trans_commit();

        // Nama di bilah atas dibaca dari session - ikut diperbarui supaya
        // tidak menampilkan nama lama sampai penjual login ulang.
        $sess = $this->session->userdata('auth_user');
        $sess['name'] = $this->input->post('name', TRUE);
        $this->session->set_userdata('auth_user', $sess);

        $this->session->set_flashdata('sukses', 'Profil tersimpan.');
        return redirect('seller/profile');
    }

    /**
     * Aturan nomor HP. Dipakai lewat 'callback_valid_phone'.
     * WAJIB public - CI memanggilnya dari luar kelas validasi, dan kalau
     * method-nya tidak ada CI menjawab dengan pesan yang membingungkan:
     * "Unable to access an error message corresponding to your field name".
     */
    /** Nama toko unik, kecuali milik toko ini sendiri. WAJIB public. */
    public function nama_toko_unik($str)
    {
        $this->load->model('toko_model');

        if ($this->toko_model->nama_dipakai($str, $this->store['id'])) {
            $this->form_validation->set_message('nama_toko_unik',
                'Nama toko "' . html_escape($this->toko_model->rapikan($str)) . '" sudah dipakai toko lain.');
            return FALSE;
        }
        return TRUE;
    }

    public function valid_phone($str)
    {
        $p = $this->normalize_phone($str);

        // Setelah dinormalkan semua jadi 628xxxxxxxxx.
        if (preg_match('/^628[0-9]{7,11}$/', $p)) {
            return TRUE;
        }

        $this->form_validation->set_message(
            'valid_phone',
            '{field} tidak valid. Contoh: 081234567890'
        );
        return FALSE;
    }

    public function valid_koordinat($str, $jenis)
    {
        $str = trim((string) $str);

        // Boleh kosong - toko yang belum sempat menaruh titik tetap bisa
        // menyimpan profilnya, hanya tidak muncul di pencarian radius.
        if ($str === '') {
            return TRUE;
        }

        if (!is_numeric($str)) {
            $this->form_validation->set_message('valid_koordinat', '{field} tidak valid.');
            return FALSE;
        }

        $n = (float) $str;
        $batas = ($jenis === 'lat') ? 90 : 180;

        if ($n < -$batas || $n > $batas) {
            $this->form_validation->set_message(
                'valid_koordinat',
                '{field} di luar jangkauan yang wajar.'
            );
            return FALSE;
        }

        /* Indonesia kira-kira di lintang -11..6 dan bujur 95..141.
           Titik di luar itu hampir pasti salah - biasanya karena lat dan
           lng tertukar, kesalahan yang sangat mudah terjadi karena
           Leaflet memakai urutan (lat, lng) sedangkan GeoJSON (lng, lat). */
        $wajar = ($jenis === 'lat')
            ? ($n >= -11 && $n <= 6)
            : ($n >= 95 && $n <= 141);

        if (!$wajar) {
            $this->form_validation->set_message(
                'valid_koordinat',
                'Titik lokasi berada di luar Indonesia. Pastikan lintang dan '
                    . 'bujur tidak tertukar.'
            );
            return FALSE;
        }

        return TRUE;
    }

    /**
     * 08xx / +62xx / 62xx -> semuanya jadi 62xx, siap dipakai WhatsApp.
     */
    protected function normalize_phone($phone)
    {
        $p = preg_replace('/[^0-9]/', '', $phone);

        if (substr($p, 0, 1) === '0') {
            return '62' . substr($p, 1);
        }
        if (substr($p, 0, 2) === '62') {
            return $p;
        }
        return '62' . $p;
    }

    /**
     * Aturan jam "HH:MM". Dipakai lewat callback_valid_jam.
     */
    public function valid_jam($str)
    {
        if ($this->rapikan_jam($str) !== NULL) {
            return TRUE;
        }
        $this->form_validation->set_message('valid_jam', '{field} tidak valid. Contoh: 08:00');
        return FALSE;
    }

    /**
     * Browser mengirim "HH:MM", sebagian "HH:MM:SS" kalau step < 60.
     * Kolom TIME MySQL juga mengembalikan "HH:MM:SS".
     * @return string|NULL "HH:MM"
     */
    protected function rapikan_jam($str)
    {
        if (!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])(?::[0-5][0-9])?$/', trim((string) $str), $m)) {
            return NULL;
        }
        return $m[1] . ':' . $m[2];
    }

    protected function bersihkan_angka_profil()
    {
        $kolom = array(
            'ongkir_kecamatan',
            'ongkir_kota',
            'ongkir_provinsi',
            'ongkir_luar',
            'gratis_ongkir_min',
        );

        foreach ($kolom as $k) {
            if (isset($_POST[$k])) {
                $bersih = preg_replace('/[^0-9]/', '', (string) $_POST[$k]);
                $_POST[$k] = $bersih;  // '' tetap '' - dibedakan dari 0
            }
        }
    }

    /**
     * @param  string|NULL $lama nama berkas avatar sekarang
     * @return string|NULL|FALSE nama berkas, avatar lama, atau FALSE bila gagal
     */
    protected function unggah_avatar($lama)
    {
        $f = isset($_FILES['avatar']) ? $_FILES['avatar'] : NULL;

        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE || $f['name'] === '') {
            return $lama;  // tidak diganti
        }
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $this->session->set_flashdata('error', $this->pesan_galat_upload($f['error']));
            return FALSE;
        }
        if (!is_uploaded_file($f['tmp_name'])) {
            $this->session->set_flashdata('error', 'Berkas avatar tidak sah.');
            return FALSE;
        }
        if ($f['size'] > 1024 * 1024) {
            $this->session->set_flashdata('error', 'Avatar maksimal 1 MB.');
            return FALSE;
        }

        // getimagesize() membaca ISI berkas - ekstensi dan header MIME
        // sama-sama bisa dipalsukan.
        $info = @getimagesize($f['tmp_name']);
        $izin = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png');
        if (defined('IMAGETYPE_WEBP')) {
            $izin[IMAGETYPE_WEBP] = 'webp';
        }

        if ($info === FALSE || !isset($izin[$info[2]])) {
            $this->session->set_flashdata('error', 'Avatar harus JPG, PNG, atau WEBP.');
            return FALSE;
        }

        $folder = FCPATH . 'upload' . DIRECTORY_SEPARATOR . 'avatar' . DIRECTORY_SEPARATOR;
        if (!is_dir($folder)) {
            @mkdir($folder, 0755, TRUE);
        }
        $nyata = realpath($folder);
        if ($nyata === FALSE || !is_writable($nyata)) {
            $this->session->set_flashdata(
                'error',
                'Folder upload/avatar/ tidak bisa ditulisi. Buat foldernya dulu.'
            );
            return FALSE;
        }

        // Nama diacak: nama dari pengguna bisa berisi "../" atau berakhiran
        // ganda seperti "foto.php.jpg".
        $nama_baru = bin2hex(random_bytes(16)) . '.' . $izin[$info[2]];

        if (!move_uploaded_file($f['tmp_name'], $nyata . DIRECTORY_SEPARATOR . $nama_baru)) {
            $this->session->set_flashdata('error', 'Gagal menyimpan avatar.');
            return FALSE;
        }

        // Ukuran diseragamkan supaya katalog rata.
        // Avatar toko cukup 400px - ditampilkan paling besar 60px.
        rapikan_gambar($nyata . DIRECTORY_SEPARATOR . $nama_baru, 400);
        @chmod($nyata . DIRECTORY_SEPARATOR . $nama_baru, 0644);

        if ($lama) {
            $path_lama = $nyata . DIRECTORY_SEPARATOR . basename($lama);
            if (is_file($path_lama)) {
                @unlink($path_lama);
            }
        }
        return $nama_baru;
    }

    /* ------------------------------------------------------------------ */

    /**
     * Proses unggah gambar.
     *
     * @param  string|NULL $gambar_lama nama file yang sedang dipakai
     * @return string|FALSE nama file baru, nama file lama, atau FALSE bila gagal
     */
    protected function unggah_gambar($gambar_lama)
    {
        $f = isset($_FILES['image']) ? $_FILES['image'] : NULL;

        $ada_file = $f && $f['error'] !== UPLOAD_ERR_NO_FILE && $f['name'] !== '';

        if (!$ada_file) {
            if ($gambar_lama) {
                return $gambar_lama;  // mengubah produk tanpa ganti gambar
            }
            $this->session->set_flashdata('upload_error', 'Gambar produk wajib diunggah.');
            return FALSE;
        }

        // ---- 1. Galat dari PHP sendiri ---------------------------------
        if ($f['error'] !== UPLOAD_ERR_OK) {
            $this->session->set_flashdata('upload_error', $this->pesan_galat_upload($f['error']));
            return FALSE;
        }

        /* is_uploaded_file memastikan berkasnya benar-benar datang dari
           unggahan HTTP, bukan path lain di server yang disisipkan lewat
           $_FILES palsu. */
        if (!is_uploaded_file($f['tmp_name'])) {
            $this->session->set_flashdata('upload_error', 'Berkas tidak sah.');
            return FALSE;
        }

        if ($f['size'] > 2 * 1024 * 1024) {
            $this->session->set_flashdata(
                'upload_error',
                'Ukuran ' . round($f['size'] / 1048576, 1) . ' MB, maksimal 2 MB.'
            );
            return FALSE;
        }

        /* ---- 2. Tipe berkas -------------------------------------------
         | getimagesize() MEMBACA ISI berkasnya, jadi jauh lebih dapat
         | dipercaya daripada ekstensi nama file atau header MIME dari
         | browser - keduanya bisa dipalsukan siapa saja.
         |
         | Ini juga menghindari tabel mimes.php CodeIgniter, yang di versi
         | lama belum mengenal webp dan bergantung pada ekstensi fileinfo
         | aktif di server. Dua hal itulah penyebab pesan
         | "The filetype you are attempting to upload is not allowed". */
        $info = @getimagesize($f['tmp_name']);

        $izin = array(
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
        );
        if (defined('IMAGETYPE_WEBP')) {  // PHP 7.1+
            $izin[IMAGETYPE_WEBP] = 'webp';
        }

        if ($info === FALSE) {
            $this->session->set_flashdata(
                'upload_error',
                'Berkas itu bukan gambar yang sah.'
            );
            return FALSE;
        }

        if (!isset($izin[$info[2]])) {
            // Sebutkan apa yang terdeteksi - pesan "tidak diizinkan" tanpa
            // menyebut jenisnya membuat orang menebak-nebak.
            $terbaca = isset($info['mime']) ? $info['mime'] : 'tidak dikenal';
            $this->session->set_flashdata(
                'upload_error',
                'Jenis berkas ' . $terbaca . ' tidak didukung. Pakai JPG, PNG, atau WEBP.'
            );
            return FALSE;
        }

        if ($info[0] > 4000 || $info[1] > 4000) {
            $this->session->set_flashdata(
                'upload_error',
                'Dimensi ' . $info[0] . 'x' . $info[1] . ' piksel terlalu besar. Maksimal 4000x4000.'
            );
            return FALSE;
        }

        // ---- 3. Folder tujuan ------------------------------------------
        $folder = $this->folder_gambar();
        if ($folder === FALSE) {
            return FALSE;
        }

        /* ---- 4. Nama acak ---------------------------------------------
         | Nama asli TIDAK dipakai sama sekali. Nama dari pengguna bisa
         | berisi "../" untuk keluar folder, atau berakhiran ganda seperti
         | "foto.php.jpg" yang pada sebagian konfigurasi server tetap
         | dieksekusi sebagai PHP. Ekstensi diambil dari hasil
         | getimagesize(), bukan dari nama yang dikirim. */
        $nama_baru = bin2hex(random_bytes(16)) . '.' . $izin[$info[2]];
        $tujuan = $folder . $nama_baru;

        if (!move_uploaded_file($f['tmp_name'], $tujuan)) {
            $this->session->set_flashdata(
                'upload_error',
                'Gagal memindahkan berkas ke ' . $folder . ' - periksa izin foldernya.'
            );
            return FALSE;
        }

        // Ukuran diseragamkan supaya katalog rata.
        rapikan_gambar($tujuan, 900);

        @chmod($tujuan, 0644);  // berkas data, tidak perlu bisa dieksekusi

        if ($gambar_lama) {
            $this->hapus_gambar($gambar_lama);
        }

        return $nama_baru;
    }

    protected function pesan_galat_upload($kode)
    {
        switch ($kode) {
            case UPLOAD_ERR_INI_SIZE:
                return 'Berkas melebihi batas upload_max_filesize di php.ini.';
            case UPLOAD_ERR_FORM_SIZE:
                return 'Berkas melebihi batas yang ditentukan formulir.';
            case UPLOAD_ERR_PARTIAL:
                return 'Berkas hanya terunggah sebagian. Coba lagi.';
            case UPLOAD_ERR_NO_TMP_DIR:
                return 'Folder sementara PHP tidak ada. Periksa upload_tmp_dir di php.ini.';
            case UPLOAD_ERR_CANT_WRITE:
                return 'Server gagal menulis berkas ke disk.';
            case UPLOAD_ERR_EXTENSION:
                return 'Unggahan dihentikan oleh salah satu ekstensi PHP.';
            default:
                return 'Unggahan gagal (kode ' . $kode . ').';
        }
    }

    /**
     * Cari folder tujuan unggahan dan pastikan benar-benar bisa dipakai.
     *
     * CI hanya berkata "The upload path does not appear to be valid" tanpa
     * menyebut path mana yang dicoba, jadi hampir mustahil dilacak. Di sini
     * path-nya diselesaikan sendiri dan disebutkan di pesan error.
     *
     * @return string|FALSE
     */
    protected function folder_gambar()
    {
        $target = FCPATH . 'upload' . DIRECTORY_SEPARATOR . 'produk' . DIRECTORY_SEPARATOR;

        // Folder dibuat kalau belum ada, daripada langsung menyerah.
        if (!is_dir($target)) {
            @mkdir($target, 0755, TRUE);
        }

        /* CI menjalankan realpath() pada upload_path. Kalau gagal (folder
           tidak ada, atau ada symlink yang tidak bisa ditelusuri), pesannya
           persis "upload path does not appear to be valid". Diselesaikan
           di sini supaya penyebabnya terlihat. */
        $nyata = realpath($target);

        if ($nyata === FALSE || !is_dir($nyata)) {
            $this->session->set_flashdata(
                'upload_error',
                'Folder tujuan tidak ditemukan: ' . $target
                    . ' - buat foldernya, lalu coba lagi.'
            );
            return FALSE;
        }

        if (!is_writable($nyata)) {
            $this->session->set_flashdata(
                'upload_error',
                'Folder ' . $nyata . ' tidak bisa ditulisi. '
                    . 'Di Linux jalankan: chmod 755 upload/produk'
            );
            return FALSE;
        }

        // CI membandingkan path dengan pemisah "/", termasuk di Windows.
        return str_replace('\\', '/', $nyata) . '/';
    }

    protected function hapus_gambar($nama)
    {
        // basename() memastikan tidak ada "../" yang menyelinap dari database.
        // basename() memastikan tidak ada "../" yang menyelinap dari database.
        $path = FCPATH . 'upload' . DIRECTORY_SEPARATOR . 'produk' . DIRECTORY_SEPARATOR . basename($nama);

        /* Berkas contoh bawaan (flower1.png dan sejenisnya) berada di
           assets/images, BUKAN di folder unggahan, jadi path di atas tidak
           akan menemukannya dan is_file() di bawah otomatis melewatinya.
           Nama file unggahan selalu acak, jadi tidak mungkin bentrok. */
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Ambil produk HANYA kalau milik toko yang sedang login.
     */
    protected function milik($id)
    {
        $p = $this
            ->db
            ->where('id', (int) $id)
            ->where('store_id', (int) $this->store['id'])
            ->get('products')
            ->row_array();
        if (!$p) {
            // 404, bukan 403. Memberi tahu "produk ini ada tapi bukan milikmu"
            // berarti membocorkan keberadaan data toko lain.
            show_404();
        }
        return $p;
    }

    /**
     * Ubah "285.000" -> 285000 pada semua kolom nominal.
     */
    protected function bersihkan_angka_post()
    {
        $tunggal = array('price');
        $jamak = array('varian_delta', 'addons_delta');

        foreach ($tunggal as $k) {
            if (isset($_POST[$k])) {
                $_POST[$k] = $this->angka($_POST[$k]);
            }
        }

        foreach ($jamak as $k) {
            if (isset($_POST[$k]) && is_array($_POST[$k])) {
                $_POST[$k] = array_map(array($this, 'angka'), $_POST[$k]);
            }
        }
    }

    /**
     * Buang titik, spasi, dan "Rp". Tanda minus di depan DIPERTAHANKAN -
     * varian boleh bernilai negatif untuk ukuran yang lebih kecil.
     */
    protected function angka($nilai)
    {
        $bersih = preg_replace('/[^0-9-]/', '', (string) $nilai);

        // Minus hanya sah di posisi paling depan.
        $minus = substr($bersih, 0, 1) === '-';
        $bersih = str_replace('-', '', $bersih);

        if ($bersih === '') {
            return '';
        }
        return ($minus ? '-' : '') . $bersih;
    }

    protected function simpan_varian($product_id)
    {
        $this->simpan_baris(
            'product_variants',
            $product_id,
            'varian_nama',
            'varian_delta',
            'varian_gambar',
            'varian_gambar_lama',
            FALSE  // boleh negatif - ukuran lebih kecil menurunkan harga
        );
    }

    protected function simpan_addons($product_id)
    {
        $this->simpan_baris(
            'product_addons',
            $product_id,
            'addons_nama',
            'addons_delta',
            'addons_gambar',
            'addons_gambar_lama',
            TRUE  // tambahan tidak pernah mengurangi harga
        );
    }

    protected function simpan_baris(
        $tabel,
        $product_id,
        $f_nama,
        $f_delta,
        $f_gambar,
        $f_gambar_lama,
        $tanpa_minus
    ) {
        $nama = (array) $this->input->post($f_nama, TRUE);
        $delta = (array) $this->input->post($f_delta);
        $lama = (array) $this->input->post($f_gambar_lama, TRUE);
        $hapus = (array) $this->input->post($f_gambar . '_hapus');

        // Gambar yang tidak lagi terpakai dikumpulkan dulu, dihapus dari
        // disk SETELAH database berhasil diperbarui.
        $sebelumnya = $this
            ->db
            ->select('image')
            ->where('product_id', (int) $product_id)
            ->get($tabel)
            ->result_array();
        $dipakai = array();

        $this->db->where('product_id', (int) $product_id)->delete($tabel);

        $urut = 1;
        foreach ($nama as $i => $n) {
            $n = trim($n);
            if ($n === '') {
                continue;
            }

            // Urutan: berkas baru > tandai hapus > gambar lama.
            $gambar = $this->ambil_gambar_baris($f_gambar, $i);

            if ($gambar === FALSE) {
                // Gagal unggah - pesannya sudah di-flashdata. Pakai yang
                // lama supaya tidak ikut hilang.
                $gambar = isset($lama[$i]) ? $lama[$i] : NULL;
            } elseif ($gambar === NULL) {
                $gambar = !empty($hapus[$i])
                    ? NULL
                    : (isset($lama[$i]) ? $lama[$i] : NULL);
            }

            if ($gambar) {
                $dipakai[] = $gambar;
            }

            $nilai = isset($delta[$i]) ? (int) $delta[$i] : 0;

            $this->db->insert($tabel, array(
                'product_id' => (int) $product_id,
                'name' => $n,
                'image' => $gambar,
                'price_delta' => $tanpa_minus ? max(0, $nilai) : $nilai,
                'sort_order' => $urut++,
            ));
        }

        // Bersihkan berkas yang sudah tidak dirujuk baris mana pun.
        foreach ($sebelumnya as $s) {
            if ($s['image'] && !in_array($s['image'], $dipakai, TRUE)) {
                $this->hapus_gambar($s['image']);
            }
        }
    }

    protected function ambil_gambar_baris($field, $i)
    {
        if (!isset($_FILES[$field]['name'][$i])) {
            return NULL;
        }

        $galat = $_FILES[$field]['error'][$i];
        if ($galat === UPLOAD_ERR_NO_FILE || $_FILES[$field]['name'][$i] === '') {
            return NULL;
        }
        if ($galat !== UPLOAD_ERR_OK) {
            $this->session->set_flashdata(
                'upload_error',
                'Gambar baris ke-' . ($i + 1) . ': ' . $this->pesan_galat_upload($galat)
            );
            return FALSE;
        }

        $tmp = $_FILES[$field]['tmp_name'][$i];

        if (!is_uploaded_file($tmp)) {
            return FALSE;
        }
        if ($_FILES[$field]['size'][$i] > 2 * 1024 * 1024) {
            $this->session->set_flashdata(
                'upload_error',
                'Gambar baris ke-' . ($i + 1) . ' melebihi 2 MB.'
            );
            return FALSE;
        }

        // getimagesize() membaca ISI berkas - ekstensi dan header MIME
        // sama-sama bisa dipalsukan.
        $info = @getimagesize($tmp);
        $izin = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png');
        if (defined('IMAGETYPE_WEBP')) {
            $izin[IMAGETYPE_WEBP] = 'webp';
        }

        if ($info === FALSE || !isset($izin[$info[2]])) {
            $this->session->set_flashdata(
                'upload_error',
                'Gambar baris ke-' . ($i + 1) . ' harus JPG, PNG, atau WEBP.'
            );
            return FALSE;
        }

        $folder = $this->folder_gambar();
        if ($folder === FALSE) {
            return FALSE;
        }

        // Nama diacak; ekstensi diambil dari hasil pembacaan berkas,
        // bukan dari nama yang dikirim browser.
        $baru = bin2hex(random_bytes(16)) . '.' . $izin[$info[2]];

        if (!move_uploaded_file($tmp, $folder . $baru)) {
            $this->session->set_flashdata(
                'upload_error',
                'Gagal menyimpan gambar baris ke-' . ($i + 1) . '.'
            );
            return FALSE;
        }

        // Ukuran diseragamkan supaya katalog rata.
        rapikan_gambar($folder . $baru, 900);
        @chmod($folder . $baru, 0644);

        return $baru;
    }

    protected function slug_unik($nama, $abaikan_id = NULL)
    {
        $this->load->helper('text');
        $dasar = url_title($nama, '-', TRUE);
        $slug = $dasar;
        $n = 2;

        while (TRUE) {
            // Slug hanya perlu unik DI DALAM toko ini, bukan seluruh sistem -
            // dua toko boleh sama-sama punya "buket-mawar-merah".
            $this->db->where('store_id', (int) $this->store['id'])->where('slug', $slug);
            if ($abaikan_id) {
                $this->db->where('id !=', (int) $abaikan_id);
            }
            if (!$this->db->count_all_results('products')) {
                return $slug;
            }
            $slug = $dasar . '-' . $n++;
        }
    }

    protected function alur_status()
    {
        /* Alur marketplace: Pesanan baru -> Diproses -> Dikirim -> Selesai.
           'preparing' (dulu "Dirangkai") tidak lagi jadi langkah sendiri,
           tapi tetap diterima supaya pesanan lama yang terlanjur berstatus
           itu bisa dilanjutkan ke Dikirim. */
        return array(
            'pending'    => 'confirmed',
            'confirmed'  => 'delivering',
            'preparing'  => 'delivering',
            'delivering' => 'delivered',
        );
    }

    public function orders()
    {
        $cari = trim((string) $this->input->get('q', TRUE));

        $this->db->from('orders')->where('store_id', (int) $this->store['id']);

        if ($cari !== '') {
            // group_start() penting: tanpa ini OR bocor keluar dan
            // mengabaikan syarat store_id.
            $this
                ->db
                ->group_start()
                ->like('order_number', $cari)
                ->or_like('customer_name', $cari)
                ->or_like('customer_phone', $cari)
                ->or_like('recipient_name', $cari)
                ->or_like('recipient_city', $cari)
                ->group_end();
        }

        /* Urutan berdasarkan APA YANG PERLU DIKERJAKAN, bukan tanggal saja.
           Diurut tanggal saja, pesanan selesai berselang-seling dengan yang
           masih menunggu, dan penjual harus memindai satu per satu untuk
           tahu mana yang perlu disentuh.

             1 Perlu diproses  - sudah dibayar, belum dikirim
             2 Dikirim         - menunggu pembeli menerima
             3 Menunggu bayar  - belum tentu jadi, tapi masih hidup
             4 Selesai
             5 Dibatalkan

           Angka kelompoknya ikut dikirim ke tampilan supaya bisa diberi
           kepala kelompok tanpa menghitung ulang di sana. */
        $prioritas = "CASE
            WHEN payment_status = 'paid' AND order_status IN ('pending','confirmed','preparing') THEN 1
            WHEN order_status = 'delivering' THEN 2
            WHEN order_status = 'cancelled' THEN 5
            WHEN order_status = 'delivered' THEN 4
            ELSE 3
        END";

        $orders = $this
            ->db
            ->select('*, (' . $prioritas . ') AS prioritas', FALSE)
            ->order_by($prioritas, '', FALSE)

            /* Dua kelompok teratas diurut dari yang PALING LAMA menunggu -
               pesanan yang tertahan tiga hari harus muncul di atas yang
               baru masuk tadi pagi. Kelompok lain tetap terbaru dulu,
               karena itu cuma riwayat. */
            ->order_by('CASE WHEN (' . $prioritas . ') <= 2 THEN created_at END', 'ASC', FALSE)
            ->order_by('created_at', 'DESC')
            ->limit(100)
            ->get()
            ->result_array();

        $alur = $this->alur_status();

        /* Keputusan "boleh apa" dihitung di controller, bukan di view.
           View yang memutuskan sendiri cepat berbeda dengan aturan server,
           dan tombol yang muncul tapi ditolak server lebih membingungkan
           daripada tombol yang tidak muncul sama sekali. */
        $belum = $this->chat_model->belum_dibaca_toko($this->store['id']);

        foreach ($orders as &$o) {
            $o['belum_chat'] = isset($belum[$o['id']]) ? (int) $belum[$o['id']] : 0;
            $o['bisa_chat']  = ($o['payment_status'] === 'paid');

            $o['boleh_batal'] = !in_array($o['order_status'], array('cancelled', 'delivered'), TRUE);
            $o['boleh_maju'] = FALSE;
            $o['status_baru'] = NULL;  // kode saja, labelnya di view
            $o['alasan'] = NULL;  // kode alasan, kalimatnya di view
            $o['boleh_undo'] = FALSE;
            $o['sisa_undo'] = 0;

            if ($o['order_status'] === 'cancelled') {
                $o['alasan'] = 'dibatalkan';
            } elseif (!isset($alur[$o['order_status']])) {
                $o['alasan'] = 'selesai';
            } elseif ($o['payment_status'] !== 'paid') {
                // Pesanan tidak diproses sebelum uangnya masuk.
                $o['alasan'] = 'belum_bayar';
            } elseif ($alur[$o['order_status']] === 'delivering' && $this->tunggu_pelunasan($o)) {
                // Pre-order ber-DP: dibuat boleh, dikirim tunggu lunas.
                $o['alasan'] = 'belum_lunas';
            } else {
                $o['boleh_maju'] = TRUE;
                $o['status_baru'] = $alur[$o['order_status']];
            }

            // Jendela pembatalan, dihitung dari catatan perubahan terakhir.
            $log = $this
                ->db
                ->select('status, created_at')
                ->where('order_id', (int) $o['id'])
                ->where('note', 'Diubah penjual')
                ->order_by('id', 'DESC')
                ->limit(1)
                ->get('order_logs')
                ->row_array();

            /* Hanya boleh dibatalkan kalau status sekarang MEMANG hasil
               perubahan itu - kalau sudah berubah lagi (misalnya oleh
               callback pembayaran), pembatalan tidak lagi masuk akal. */
            if ($log && $log['status'] === $o['order_status']) {
                $lewat = time() - strtotime($log['created_at']);
                if ($lewat < self::UNDO_DETIK) {
                    $o['boleh_undo'] = TRUE;
                    $o['sisa_undo'] = (int) ceil((self::UNDO_DETIK - $lewat) / 60);
                }
            }
        }
        unset($o);

        $data = array(
            'orders' => $orders,
            'cari' => $cari,
            'undo_menit' => (int) (self::UNDO_DETIK / 60),
            'bukti_min'  => $this->bukti_sampai_min(),
        );
        $this->render('seller/v_orders', $data);
    }

    /**
     * Majukan status satu langkah.  POST seller/ubah_status/{id}
     *
     * WAJIB POST. Tautan GET yang mengubah data bisa terpicu sendiri oleh
     * prefetch browser, pemindai antivirus, atau preview tautan WhatsApp -
     * tanpa ada yang menekan apa pun.
     */
    /**
     * Kolom yang ikut berubah bersama status.
     *
     * Kurir & resi opsional: banyak UMKM mengantar sendiri tanpa ekspedisi,
     * dan mewajibkan resi membuat mereka mengisi angka asal-asalan.
     */
    protected function data_status($baru)
    {
        $d = array('order_status' => $baru);

        if ($baru === 'delivering') {
            $kurir = trim((string) $this->input->post('courier', TRUE));
            $resi  = trim((string) $this->input->post('tracking_number', TRUE));

            $d['courier']         = $kurir !== '' ? mb_substr($kurir, 0, 50) : NULL;
            $d['tracking_number'] = $resi  !== '' ? mb_substr($resi, 0, 60)  : NULL;
            $d['shipped_at']      = date('Y-m-d H:i:s');
        }
        if ($baru === 'delivered') {
            $d['completed_at'] = date('Y-m-d H:i:s');
        }
        return $d;
    }

    public function ubah_status($id = NULL)
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }

        $order = $this->pesanan_milik($id);
        $alur = $this->alur_status();

        if ($order['order_status'] === 'cancelled') {
            $this->session->set_flashdata('error', 'Pesanan sudah dibatalkan.');
            return redirect('seller/orders');
        }
        if (!isset($alur[$order['order_status']])) {
            $this->session->set_flashdata('error', 'Status pesanan sudah final.');
            return redirect('seller/orders');
        }
        if ($order['payment_status'] !== 'paid') {
            $this->session->set_flashdata(
                'error',
                'Pesanan ini belum dibayar. Tunggu pembayaran masuk dulu.'
            );
            return redirect('seller/orders');
        }

        // Status tujuan dari alur di SERVER, tidak dikirim lewat form.
        $baru = $alur[$order['order_status']];

        if ($baru === 'delivering' && $this->tunggu_pelunasan($order)) {
            $this->session->set_flashdata('error',
                'Pesanan pre-order ini baru dibayar uang mukanya. Kirim setelah pembeli melunasi sisanya.');
            return redirect('seller/orders');
        }

        /* Bukti barang sampai: wajib sejumlah foto sebelum pesanan boleh
           ditandai selesai. Diperiksa di server - tombol di daftar pesanan
           pun diarahkan ke formulir unggah, tapi permintaan langsung tanpa
           foto tetap ditolak di sini. */
        $bukti = array();
        $min_bukti = $baru === 'delivered' ? $this->bukti_sampai_min() : 0;
        if ($min_bukti > 0) {
            $bukti = $this->simpan_bukti_sampai($min_bukti);
            if ($bukti === FALSE) {
                return redirect('seller/chat/' . $order['id'] . '#bukti-sampai');
            }
        }

        $this->db->trans_begin();

        $this
            ->db
            ->where('id', (int) $order['id'])
            ->where('store_id', (int) $this->store['id'])  // sabuk pengaman kedua
            ->where('order_status', $order['order_status'])  // cegah klik ganda
            ->update('orders', $this->data_status($baru));

        if ($this->db->affected_rows() < 1) {
            $this->db->trans_rollback();
            $this->hapus_foto_chat($bukti);
            $this->session->set_flashdata(
                'error',
                'Status sudah berubah di tempat lain. Muat ulang halaman.'
            );
            return redirect('seller/orders');
        }

        /* DUA baris catatan. Yang pertama menandai perubahan oleh penjual
           (dipakai menghitung jendela pembatalan), yang kedua menyimpan
           status SEBELUMNYA - tanpa itu tidak ada cara tahu harus
           dikembalikan ke mana. */
        $this->db->insert('order_logs', array(
            'order_id' => (int) $order['id'],
            'status' => $baru,
            'note' => 'Diubah penjual',
        ));
        $this->db->insert('order_logs', array(
            'order_id' => (int) $order['id'],
            'status' => $order['order_status'],
            'note' => 'sebelum',
        ));

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            $this->hapus_foto_chat($bukti);
            $this->session->set_flashdata('error', 'Gagal mengubah status.');
            return redirect('seller/orders');
        }
        $this->db->trans_commit();

        /* Foto bukti masuk ke percakapan pesanan: pembeli melihatnya, dan
           admin memakainya kalau nanti ada sengketa. */
        if ($bukti) {
            $this->load->model('chat_model');
            $ket = trim((string) $this->input->post('catatan_bukti', TRUE));
            foreach ($bukti as $i => $nama) {
                $this->chat_model->kirim($order['id'], 'seller', 'foto',
                    'Bukti barang sampai (' . ($i + 1) . '/' . count($bukti) . ')'
                        . ($i === 0 && $ket !== '' ? ': ' . mb_substr($ket, 0, 300) : ''),
                    $nama, $this->me['id']);
            }
        }

        // Pembeli diberi tahu lewat percakapan pesanan - di situ juga nomor
        // resinya tersimpan dan mudah ditemukan lagi.
        if ($baru === 'delivering') {
            $this->load->model('chat_model');
            $kurir = trim((string) $this->input->post('courier', TRUE));
            $resi  = trim((string) $this->input->post('tracking_number', TRUE));
            $this->chat_model->sistem($order['id'], 'Pesanan dikirim'
                . ($kurir ? ' lewat ' . $kurir : '')
                . ($resi ? '. Nomor resi: ' . $resi : '') . '.');
        }

        $this->load->library('notifikasi_lib');
        $kurir = trim((string) $this->input->post('courier', TRUE));
        $resi  = trim((string) $this->input->post('tracking_number', TRUE));
        $this->notifikasi_lib->status_pesanan($order, $baru,
            ($baru === 'delivering' && ($kurir || $resi))
                ? trim(($kurir ? 'Kurir: ' . $kurir . '. ' : '') . ($resi ? 'Resi: ' . $resi : ''))
                : NULL);

        $this->session->set_flashdata(
            'sukses',
            'Status ' . $order['order_number'] . ' diperbarui. Salah pencet? '
                . 'Masih bisa dibatalkan dalam ' . (self::UNDO_DETIK / 60) . ' menit.'
        );

        return redirect('seller/orders');
    }

    /**
     * Batalkan perubahan status terakhir.  POST seller/undo_status/{id}
     *
     * Konfirmasi saja tidak cukup mencegah salah pencet - orang terbiasa
     * menekan "Ya" tanpa membaca. Jendela ini menangkap kesalahan yang
     * sudah terlanjur terjadi.
     */
    public function undo_status($id = NULL)
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }

        $order = $this->pesanan_milik($id);

        $log = $this
            ->db
            ->select('id, status, created_at')
            ->where('order_id', (int) $order['id'])
            ->where('note', 'Diubah penjual')
            ->order_by('id', 'DESC')
            ->limit(1)
            ->get('order_logs')
            ->row_array();

        if (!$log || $log['status'] !== $order['order_status']) {
            $this->session->set_flashdata('error', 'Tidak ada perubahan yang bisa dibatalkan.');
            return redirect('seller/orders');
        }

        if ((time() - strtotime($log['created_at'])) >= self::UNDO_DETIK) {
            $this->session->set_flashdata(
                'error',
                'Batas waktu pembatalan sudah lewat (' . (self::UNDO_DETIK / 60)
                    . ' menit). Hubungi admin kalau perlu diperbaiki.'
            );
            return redirect('seller/orders');
        }

        // Status sebelumnya dicatat tepat SESUDAH baris 'Diubah penjual',
        // jadi id-nya pasti lebih besar.
        $sebelum = $this
            ->db
            ->select('id, status')
            ->where('order_id', (int) $order['id'])
            ->where('note', 'sebelum')
            ->where('id >', (int) $log['id'])
            ->order_by('id', 'ASC')
            ->limit(1)
            ->get('order_logs')
            ->row_array();

        if (!$sebelum) {
            $this->session->set_flashdata('error', 'Status sebelumnya tidak tercatat.');
            return redirect('seller/orders');
        }

        $this->db->trans_begin();

        $this
            ->db
            ->where('id', (int) $order['id'])
            ->where('store_id', (int) $this->store['id'])
            ->where('order_status', $order['order_status'])
            ->update('orders', array(
                'order_status' => $sebelum['status'],
                // Mundur dari Dikirim/Selesai: tanggal kirim & selesai ikut
                // dibersihkan supaya tidak tertinggal tanggal yang tak berlaku.
                'shipped_at'   => in_array($sebelum['status'], array('pending', 'confirmed', 'preparing'), TRUE) ? NULL : $order['shipped_at'],
                'completed_at' => NULL,
            ));

        /* Kedua catatan dihapus. Riwayat yang dilihat pembeli sebaiknya
           menampilkan perjalanan pesanan yang sebenarnya - bukan kesalahan
           penjual lalu koreksinya, yang justru menimbulkan kecemasan. */
        $this
            ->db
            ->where_in('id', array((int) $log['id'], (int) $sebelum['id']))
            ->delete('order_logs');

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            $this->session->set_flashdata('error', 'Gagal membatalkan.');
            return redirect('seller/orders');
        }
        $this->db->trans_commit();

        $this->session->set_flashdata(
            'sukses',
            'Status ' . $order['order_number'] . ' dikembalikan ke tahap sebelumnya.'
        );

        return redirect('seller/orders');
    }

    /**
     * Ambil pesanan HANYA kalau milik toko yang sedang login.
     *
     * Tanpa ini, mengganti angka id di URL cukup untuk mengubah status
     * pesanan toko lain. 404, bukan 403 - memberi tahu "pesanan ini ada
     * tapi bukan milikmu" berarti membocorkan keberadaan data toko lain.
     */

    protected function render($view, $data = array())
    {
        $data['me'] = $this->me;
        $data['store'] = $this->store;
        $this->load->view('admin/v_admin_header', $data);
        $this->load->view($view, $data);
        $this->load->view('admin/v_admin_footer');
    }

    /** Pre-order ber-DP yang sisanya belum dilunasi. */
    protected function tunggu_pelunasan(array $o)
    {
        return ! empty($o['dp_jumlah']) && empty($o['lunas_at']);
    }

    /**
     * Ingatkan pembeli melunasi pre-order.  POST seller/ingatkan_lunas/{id}
     * Dikirim lewat WhatsApp dan percakapan pesanan, dengan tautan langsung
     * ke halaman pesanan - pembeli tinggal menekan "Lunasi".
     */
    public function ingatkan_lunas($id = NULL)
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        $o = $this->pesanan_milik($id);
        if ( ! $this->tunggu_pelunasan($o) || $o['payment_status'] !== 'paid') {
            $this->session->set_flashdata('error', 'Pesanan ini tidak menunggu pelunasan.');
            return redirect('seller/orders');
        }

        $sisa = (int) $o['total'] - (int) $o['dp_jumlah'];
        $url  = site_url('checkout/done/' . $o['order_number'] . '/' . $o['access_token']);
        $isi  = 'Pesanan pre-order ' . $o['order_number'] . ' dari ' . $this->store['name']
              . ' sudah siap. Mohon lunasi sisa ' . rupiah($sisa) . ' supaya bisa segera dikirim: ' . $url;

        $this->chat_model->sistem($o['id'], 'Penjual meminta pelunasan sisa ' . rupiah($sisa) . '.');
        $this->load->library('notifikasi_lib');
        $this->notifikasi_lib->wa($o['customer_phone'], $isi, 'minta_pelunasan');

        $this->session->set_flashdata('sukses', 'Pengingat pelunasan dikirim ke pembeli.');
        return redirect('seller/orders');
    }

    public function batal_pesanan($id = NULL)
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }

        $order = $this->pesanan_milik($id);
        $alasan = trim((string) $this->input->post('alasan', TRUE));

        if ($order['order_status'] === 'cancelled') {
            $this->session->set_flashdata('error', 'Pesanan ini sudah dibatalkan.');
            return redirect('seller/orders');
        }

        /* Yang sudah selesai tidak bisa dibatalkan - barangnya sudah di tangan
           pembeli. Kalau ada masalah setelah itu, urusannya refund, bukan
           pembatalan. */
        if ($order['order_status'] === 'delivered') {
            $this->session->set_flashdata(
                'error',
                'Pesanan yang sudah diterima tidak bisa dibatalkan.'
            );
            return redirect('seller/orders');
        }

        if (mb_strlen($alasan) < 5) {
            // Alasan diwajibkan: pembeli berhak tahu kenapa pesanannya
            // dibatalkan, dan penjual jadi berpikir dua kali.
            $this->session->set_flashdata(
                'error',
                'Tulis alasan pembatalan minimal 5 karakter.'
            );
            return redirect('seller/orders');
        }

        $this->db->trans_begin();

        $this
            ->db
            ->where('id', (int) $order['id'])
            ->where('store_id', (int) $this->store['id'])
            ->where('order_status !=', 'cancelled')
            ->update('orders', array('order_status' => 'cancelled'));

        if ($this->db->affected_rows() < 1) {
            $this->db->trans_rollback();
            $this->session->set_flashdata('error', 'Status sudah berubah. Muat ulang halaman.');
            return redirect('seller/orders');
        }

        $this->db->insert('order_logs', array(
            'order_id' => (int) $order['id'],
            'status' => 'cancelled',
            'note' => 'Dibatalkan toko: ' . $alasan,
        ));

        // Pesanan lunas sudah memotong stok - dikembalikan supaya barangnya
        // bisa dijual lagi. Pesanan belum lunas tidak pernah memotong stok.
        if ($order['payment_status'] === 'paid') {
            $this->load->library('stok_lib');
            $this->stok_lib->kembalikan($order['id']);
        }
        $this->order_model->lepas_voucher($order['id']);

        if ($this->db->trans_status() === FALSE) {
            $this->db->trans_rollback();
            $this->session->set_flashdata('error', 'Gagal membatalkan pesanan.');
            return redirect('seller/orders');
        }
        $this->db->trans_commit();

        /* Uang TIDAK dikembalikan otomatis. Duitku tidak menyediakan refund
           lewat API, jadi ini harus ditransfer manual ke pembeli - dan
           penjual perlu diingatkan, bukan dibiarkan mengira sudah beres. */
        $this->load->library('notifikasi_lib');
        $this->notifikasi_lib->status_pesanan($order, 'cancelled', 'Alasan dari toko: ' . $alasan);

        $pesan = 'Pesanan ' . $order['order_number'] . ' dibatalkan.';
        if ($order['payment_status'] === 'paid') {
            $pesan .= ' PESANAN INI SUDAH DIBAYAR ' . rupiah($order['total'])
                . ' - hubungi pembeli dan kembalikan uangnya secara manual.';
        }
        $this->session->set_flashdata('sukses', $pesan);

        return redirect('seller/orders');
    }

    protected function sapu_ringan()
    {
        /* Dibatasi sekali per 5 menit. Tanpa ini, menekan F5 sepuluh kali
           berarti sepuluh kali query pembersihan. */
        $lalu = (int) $this->session->userdata('sapu_terakhir');
        if ($lalu && (time() - $lalu) < self::SAPU_JEDA) {
            return;
        }
        $this->session->set_userdata('sapu_terakhir', time());

        $this->config->load('duitku', TRUE);
        $cfg = $this->config->item('duitku', 'duitku');

        // Batas kedaluwarsa diturunkan dari masa berlaku invoice, bukan
        // angka terpisah yang harus dijaga tetap selaras.
        $jam = (int) ceil((int) $cfg['expiry_period'] / 60);

        $n = $this->order_model->tandai_kedaluwarsa($jam);

        if ($n > 0) {
            $this->session->set_flashdata(
                'info',
                $n . ' pesanan yang tidak terbayar otomatis dibatalkan.'
            );
        }
    }



    /**
     * Kirim foto ke pembeli.  POST seller/kirim_foto/{id}
     *
     * Misalnya foto paket sebelum dikirim, atau bukti serah terima. Di
     * marketplace foto seperti ini yang dipakai saat ada keluhan "barang
     * tidak sesuai" - jadi disimpan di percakapan pesanan, bukan WhatsApp.
     */
    public function kirim_foto($id = NULL)
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }

        $order  = $this->pesanan_milik($id);
        $gambar = $this->unggah_foto_chat('foto');

        if ($gambar === FALSE) {
            return redirect('seller/chat/' . $order['id']);
        }
        if ($gambar === NULL) {
            $this->session->set_flashdata('error', 'Pilih fotonya dulu.');
            return redirect('seller/chat/' . $order['id']);
        }

        $this->chat_model->kirim(
            $order['id'],
            'seller',
            'foto',
            trim((string) $this->input->post('catatan', TRUE)) ?: NULL,
            $gambar,
            $this->me['id']
        );

        $this->session->set_flashdata('sukses', 'Foto terkirim ke pembeli.');
        return redirect('seller/chat/' . $order['id']);
    }

    /**
     * Kotak masuk pesan.  GET seller/pesan[/{id}]
     *
     * Di layar lebar: daftar percakapan di kiri, isinya di kanan - penjual
     * bisa membalas beberapa pembeli tanpa bolak-balik ke daftar pesanan.
     * Di HP: daftarnya saja; menyentuh satu baris membuka halaman chat.
     */
    /** GET seller/conv_baru/{id}?sejak=N [AJAX] */
    public function conv_baru($id = NULL)
    {
        $c = $this->conv_milik($id);
        $baru = $this->chat_model->pesan_conv($c['id'], (int) $this->input->get('sejak'));

        if ($baru && $this->input->get('dibaca') !== '0') {
            $this->chat_model->tandai_dibaca_conv($c['id'], 'seller');
        }
        return $this->json_chat(array('ok' => TRUE, 'pesan' => $baru));
    }

    /** POST seller/conv_kirim/{id} [AJAX] */
    public function conv_kirim($id = NULL)
    {
        $c   = $this->conv_milik($id);
        $isi = trim((string) $this->input->post('isi', TRUE));

        if ($isi === '') {
            return $this->json_chat(array('ok' => FALSE, 'pesan' => 'Pesan kosong.'), 422);
        }

        $this->chat_model->kirim_conv($c['id'], 'seller', 'teks', mb_substr($isi, 0, 1000),
                                      NULL, $this->me['id']);
        return $this->json_chat(array('ok' => TRUE));
    }

    /**
     * Wadah percakapan milik TOKO ini, atau 404. Dicocokkan ke store_id -
     * tanpa itu, menaikkan angka di alamat cukup untuk membaca percakapan
     * toko lain.
     */
    protected function conv_milik($id)
    {
        $c = $this->chat_model->conv_row($id);

        if ( ! $c || (int) $c['store_id'] !== (int) $this->store['id']) {
            show_404();
        }
        return $c;
    }

    /**
     * Ulasan produk toko ini, dengan kolom balasan.
     * GET  seller/ulasan
     * POST seller/balas/{id}
     */
    /* =====================================================================
       REFUND & PENDAPATAN
       ===================================================================== */

    /** Permintaan pengembalian dana untuk toko ini. GET seller/refund */
    public function refund()
    {
        $this->load->model('refund_model');

        $this->render('seller/v_refund', array(
            'daftar' => $this->refund_model->daftar_toko($this->store['id']),
            'baru'   => count($this->refund_model->daftar_toko($this->store['id'], 'diminta')),
        ));
    }

    /** POST seller/refund_putus/{id} */
    public function refund_putus($id = NULL)
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }

        $this->load->model('refund_model');

        $hasil = $this->refund_model->putuskan(
            $id, $this->store['id'],
            $this->input->post('setuju') === '1',
            $this->input->post('catatan', TRUE)
        );

        $this->session->set_flashdata($hasil['ok'] ? 'sukses' : 'error', $hasil['pesan']);
        return redirect('seller/refund');
    }

    /** Pendapatan toko dan riwayat pencairan. GET seller/pendapatan */
    public function pendapatan()
    {
        $this->load->library('pendapatan_lib');

        $data = array(
            'siap'      => $this->pendapatan_lib->siap_cair($this->store['id']),
            'tertahan'  => $this->pendapatan_lib->tertahan($this->store['id']),
            'sudah'     => $this->pendapatan_lib->sudah_cair($this->store['id']),
            'komisi'    => $this->pendapatan_lib->komisi_persen(),
            'toko'      => $this->store,

            'pesanan'   => $this->db
                ->select('order_number, created_at, order_status, subtotal, shipping_fee,
                          total, fee_platform, net_store, payout_id', FALSE)
                ->where('store_id', (int) $this->store['id'])
                ->where('payment_status', 'paid')
                ->order_by('created_at', 'DESC')
                ->limit(40)
                ->get('orders')->result_array(),

            'payout'    => $this->db->where('store_id', (int) $this->store['id'])
                                    ->order_by('created_at', 'DESC')
                                    ->limit(20)
                                    ->get('payouts')->result_array(),
        );

        $this->render('seller/v_pendapatan', $data);
    }

    /** Simpan rekening untuk pencairan. POST seller/rekening */
    public function rekening()
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }

        $this->db->where('id', (int) $this->store['id'])->update('stores', array(
            'bank_nama'      => trim((string) $this->input->post('bank_nama', TRUE)) ?: NULL,
            'bank_nomor'     => trim((string) $this->input->post('bank_nomor', TRUE)) ?: NULL,
            'bank_atas_nama' => trim((string) $this->input->post('bank_atas_nama', TRUE)) ?: NULL,
        ));

        $this->session->set_flashdata('sukses', 'Rekening disimpan.');
        return redirect('seller/pendapatan');
    }

    public function ulasan()
    {
        $this->load->model('review_model');

        $hal    = max(1, (int) $this->input->get('page'));
        $saring = $this->input->get('saring');

        $opsi = array('limit' => 10, 'offset' => ($hal - 1) * 10);

        /* "Belum dibalas" jadi saringan tersendiri, bukan sekadar diurutkan
           ke atas: penjual yang membuka halaman ini biasanya memang mau
           membalas, dan daftar campur membuatnya memindai satu per satu. */
        $data = array(
            'toko_slug' => $this->store['slug'],
            'ringkasan' => $this->review_model->ringkasan('toko', $this->store['id']),
            'ulasan'    => $this->review_model->daftar_toko_penjual($this->store['id'], $saring, $opsi),
            'belum'     => $this->review_model->belum_dibalas($this->store['id']),
            'saring'    => $saring,
            'hal'       => $hal,
            'hal_total' => max(1, (int) ceil(
                $this->review_model->hitung_toko_penjual($this->store['id'], $saring) / 10)),
        );

        $this->render('seller/v_ulasan', $data);
    }

    public function balas($id = NULL)
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }

        $this->load->model('review_model');

        $ok = $this->review_model->balas($id, $this->store['id'],
                                         $this->input->post('balasan', TRUE));

        $this->session->set_flashdata($ok ? 'sukses' : 'error',
            $ok ? 'Balasan terkirim.' : 'Balasan gagal disimpan.');

        return redirect('seller/ulasan');
    }

    public function pesan($id = NULL)
    {
        $data = array(
            'daftar' => $this->chat_model->inbox_toko_conv($this->store['id']),
            'aktif'  => NULL,
            'pesan'  => array(),
        );

        if ($id) {
            /* $id di sini adalah id PERCAKAPAN, bukan id pesanan - satu
               halaman melayani percakapan pesanan maupun tanya sebelum beli. */
            $data['aktif'] = $this->conv_milik($id);
            $this->chat_model->tandai_dibaca_conv($data['aktif']['id'], 'seller');
            $data['pesan'] = $this->chat_model->pesan_conv($data['aktif']['id']);

            // Hitungan di daftar diambil ulang supaya baris yang baru dibuka
            // tidak lagi menunjukkan angka merah.
            $data['daftar'] = $this->chat_model->inbox_toko_conv($this->store['id']);
        }

        $this->render('seller/v_pesan', $data);
    }

    /**
     * Daftar percakapan untuk gelembung chat.  GET seller/inbox_json [AJAX]
     *
     * Alamat endpoint tiap percakapan ikut dikirim dari server, bukan
     * disusun di JavaScript: sisi penjual memakai id pesanan sedangkan sisi
     * pembeli memakai nomor + token, dan menyusunnya di browser berarti
     * menyalin aturan itu ke tempat kedua yang gampang ketinggalan.
     */
    public function inbox_json()
    {
        $daftar = array();
        $total  = 0;

        foreach ($this->chat_model->inbox_toko_conv($this->store['id'], 30) as $d) {
            $total += (int) $d['belum'];
            $daftar[] = array(
                'id'      => (int) $d['id'],
                'nomor'   => $d['order_number'] ?: 'Tanya sebelum beli',
                'lawan'   => $d['lawan'],
                'status'  => $d['order_status'],
                // Teks status dibuat di server, bukan dipetakan ulang di
                // JavaScript: dua daftar label untuk hal yang sama cepat
                // berbeda begitu salah satunya diubah.
                // Percakapan tanpa pesanan tidak punya status pesanan.
                'status_teks' => $d['order_id'] ? label_status($d['order_status']) : 'Belum memesan',
                'cuplik'  => $d['pesan_akhir'] ?: ($d['gambar_akhir'] ? 'Mengirim foto' : ''),
                'waktu'   => $d['waktu_akhir'] ?: $d['created_at'],
                'belum'   => (int) $d['belum'],
                'url_baru'  => site_url('seller/conv_baru/' . (int) $d['id']),
                'url_kirim' => site_url('seller/conv_kirim/' . (int) $d['id']),
                'url_buka'  => site_url('seller/pesan/' . (int) $d['id']),
            );
        }

        return $this->json_chat(array('ok' => TRUE, 'total' => $total, 'daftar' => $daftar));
    }

    /** Halaman percakapan satu pesanan. GET seller/chat/{id} */
    public function chat($id = NULL)
    {
        $order = $this->pesanan_milik($id);
        $this->chat_model->tandai_dibaca($order['id'], 'seller');

        $toko = $this->db->where('id', (int) $this->store['id'])
            ->get('stores')->row_array();

        $data = array(
            'order'    => $order,
            'pesan'    => $this->chat_model->pesan($order['id']),
            'toko'     => $toko,
            'items'    => $this->order_model->items($order['id']),
        );
        $this->load->library('ekspedisi_lib');
        $data['kurir_daftar'] = $this->ekspedisi_lib->daftar();
        $data['lacak'] = $order['order_status'] === 'delivering'
            ? $this->ekspedisi_lib->lacak($order['courier'], $order['tracking_number']) : NULL;
        $data['bukti_min'] = $this->bukti_sampai_min();
        $this->render('seller/v_chat', $data);
    }

    /** Kirim pesan teks. POST seller/chat_kirim/{id} [AJAX] */
    public function chat_kirim($id = NULL)
    {
        $order = $this->pesanan_milik($id);
        $isi   = trim((string) $this->input->post('isi', TRUE));

        if ($isi === '') {
            return $this->json_chat(array('ok' => FALSE, 'pesan' => 'Pesan kosong.'), 422);
        }

        $this->chat_model->kirim($order['id'], 'seller', 'teks', $isi, NULL, $this->me['id']);
        return $this->json_chat(array('ok' => TRUE));
    }

    /** Ambil pesan baru. GET seller/chat_baru/{id}?sejak=N&dibaca=1 [AJAX] */
    public function chat_baru($id = NULL)
    {
        $order = $this->pesanan_milik($id);
        $sejak = (int) $this->input->get('sejak');

        $baru = $this->chat_model->pesan($order['id'], $sejak);

        /* Ditandai dibaca hanya kalau halamannya benar-benar dilihat.
           Halaman chat penjual selalu "terbuka", tapi tab-nya bisa di
           latar - JS mengirim dibaca=0 saat itu. */
        if ($baru && $this->input->get('dibaca') !== '0') {
            $this->chat_model->tandai_dibaca($order['id'], 'seller');
        }

        return $this->json_chat(array(
            'ok'         => TRUE,
            'pesan'      => $baru,
            'order_status' => $order['order_status'],
        ));
    }
 
    /* ------------------------------------------------------------------ */

    /**
     * Unggah satu foto untuk percakapan.
     *
     * Berdiri sendiri, tidak memanggil helper dari patch lain.
     *
     * @param  string $field nama input file
     * @return string|NULL|FALSE nama berkas, NULL bila kosong, FALSE bila gagal
     */
    protected function unggah_foto_chat($field, $berkas = NULL)
    {
        $f = $berkas !== NULL ? $berkas : (isset($_FILES[$field]) ? $_FILES[$field] : NULL);

        if (! $f || $f['error'] === UPLOAD_ERR_NO_FILE || $f['name'] === '') {
            return NULL;
        }

        if ($f['error'] !== UPLOAD_ERR_OK) {
            $pesan = ($f['error'] === UPLOAD_ERR_INI_SIZE || $f['error'] === UPLOAD_ERR_FORM_SIZE)
                ? 'Foto terlalu besar untuk diunggah server.'
                : 'Gagal mengunggah foto (kode ' . $f['error'] . ').';
            $this->session->set_flashdata('error', $pesan);
            return FALSE;
        }

        if (! is_uploaded_file($f['tmp_name'])) {
            $this->session->set_flashdata('error', 'Berkas tidak sah.');
            return FALSE;
        }

        if ($f['size'] > 4 * 1024 * 1024) {
            $this->session->set_flashdata(
                'error',
                'Foto maksimal 4 MB. Ukuran berkas ini '
                    . round($f['size'] / 1048576, 1) . ' MB.'
            );
            return FALSE;
        }

        /* getimagesize() membaca ISI berkas. Ekstensi dan header MIME
           sama-sama bisa dipalsukan - hanya isinya yang tidak bisa. */
        $info = @getimagesize($f['tmp_name']);
        $izin = array(IMAGETYPE_JPEG => 'jpg', IMAGETYPE_PNG => 'png');
        if (defined('IMAGETYPE_WEBP')) {
            $izin[IMAGETYPE_WEBP] = 'webp';
        }

        if ($info === FALSE || ! isset($izin[$info[2]])) {
            $this->session->set_flashdata('error', 'Foto harus JPG, PNG, atau WEBP.');
            return FALSE;
        }

        $folder = FCPATH . 'upload' . DIRECTORY_SEPARATOR . 'produk' . DIRECTORY_SEPARATOR;
        if (! is_dir($folder)) {
            @mkdir($folder, 0755, TRUE);
        }

        $nyata = realpath($folder);
        if ($nyata === FALSE || ! is_writable($nyata)) {
            $this->session->set_flashdata(
                'error',
                'Folder upload/produk/ tidak bisa ditulisi.'
            );
            return FALSE;
        }

        /* Nama diacak; ekstensi diambil dari hasil pembacaan berkas, bukan
           dari nama kiriman browser - nama seperti "foto.php.jpg" tidak
           akan menghasilkan berkas .php. */
        $nama = bin2hex(random_bytes(16)) . '.' . $izin[$info[2]];

        if (! move_uploaded_file($f['tmp_name'], $nyata . DIRECTORY_SEPARATOR . $nama)) {
            $this->session->set_flashdata('error', 'Gagal menyimpan foto.');
            return FALSE;
        }
        @chmod($nyata . DIRECTORY_SEPARATOR . $nama, 0644);

        // Foto chat ikut diseragamkan supaya gelembung pesan tidak melar
        // mengikuti foto yang sangat tinggi.
        rapikan_gambar($nyata . DIRECTORY_SEPARATOR . $nama, 900);

        return $nama;
    }

    /** Jumlah minimal foto bukti saat menandai selesai (0 = tidak wajib). */
    protected function bukti_sampai_min()
    {
        $this->load->library('pengaturan_lib');
        return max(0, min(5, (int) $this->pengaturan_lib->get('bukti_sampai_min')));
    }

    /**
     * Simpan foto bukti barang sampai (input bukti[]).
     *
     * @return array|FALSE nama berkas; FALSE (flash galat sudah diisi)
     *                     kalau jumlahnya kurang atau ada berkas yang ditolak
     */
    protected function simpan_bukti_sampai($min)
    {
        $f = isset($_FILES['bukti']) && is_array($_FILES['bukti']['name']) ? $_FILES['bukti'] : NULL;
        $daftar = array();
        if ($f) {
            foreach ($f['name'] as $i => $nama) {
                if ($f['error'][$i] === UPLOAD_ERR_NO_FILE || $nama === '') {
                    continue;
                }
                $daftar[] = array('name' => $nama, 'type' => $f['type'][$i], 'tmp_name' => $f['tmp_name'][$i],
                                  'error' => $f['error'][$i], 'size' => $f['size'][$i]);
            }
        }
        if (count($daftar) < $min) {
            $this->session->set_flashdata('error',
                'Unggah minimal ' . $min . ' foto bukti barang sudah sampai (mis. barang di tujuan dan serah terima ke penerima).');
            return FALSE;
        }
        $daftar = array_slice($daftar, 0, 5);

        $simpan = array();
        foreach ($daftar as $b) {
            $nama = $this->unggah_foto_chat('bukti', $b);
            if ( ! $nama) {
                $this->hapus_foto_chat($simpan);
                if ($nama === NULL) {
                    $this->session->set_flashdata('error', 'Ada foto bukti yang kosong. Pilih ulang fotonya.');
                }
                return FALSE;
            }
            $simpan[] = $nama;
        }
        return $simpan;
    }

    protected function hapus_foto_chat(array $nama)
    {
        foreach ($nama as $n) {
            $p = FCPATH . 'upload' . DIRECTORY_SEPARATOR . 'produk' . DIRECTORY_SEPARATOR . basename($n);
            if (is_file($p)) {
                @unlink($p);
            }
        }
    }

    protected function json_chat($data, $kode = 200)
    {
        $data['csrf_name'] = $this->security->get_csrf_token_name();
        $data['csrf_hash'] = $this->security->get_csrf_hash();

        return $this->output->set_status_header($kode)
            ->set_content_type('application/json')
            ->set_output(json_encode($data));
    }

    /**
     * Ambil pesanan HANYA kalau milik toko yang sedang login.
     *
     * LEWATI kalau method ini sudah ada di Seller.php kamu (dari patch
     * ubah status). Kalau belum ada, sisipkan juga.
     *
     * Tanpa ini, mengganti angka id di URL cukup untuk membaca percakapan
     * toko lain. 404, bukan 403 - memberi tahu "pesanan ini ada tapi bukan
     * milikmu" berarti membocorkan keberadaan data toko lain.
     */
    protected function pesanan_milik($id)
    {
        $o = $this->db->where('id', (int) $id)
            ->where('store_id', (int) $this->store['id'])
            ->get('orders')->row_array();
        if (! $o) {
            show_404();
        }
        return $o;
    }

    public function notif()
    {
        $this->load->model('chat_model');

        $belum = $this->chat_model->belum_dibaca_toko($this->store['id']);

        /* Pesanan yang butuh tindakan penjual: sudah dibayar tapi belum
           dikirim. Termasuk status 'confirmed' - mark_paid() langsung
           menaikkan status ke sana begitu pembayaran masuk, jadi memeriksa
           'pending' saja membuat lencana ini tidak pernah muncul sama
           sekali. Pembelinya sudah membayar dan sedang menunggu. */
        $menunggu = $this->db->select('id')
            ->where('store_id', (int) $this->store['id'])
            ->where('payment_status', 'paid')
            ->where_in('order_status', array('pending', 'confirmed', 'preparing'))
            ->get('orders')->result_array();

        /* Pesanan terbaru yang sudah dibayar. Nomornya dikirim supaya
           JavaScript bisa membedakan "ada pesanan baru SEJAK pemeriksaan
           terakhir" dari "masih ada pesanan lama yang belum diproses" -
           tanpa itu, nadanya akan berbunyi terus setiap 15 detik selama
           ada satu pesanan yang belum disentuh. */
        $terbaru = $this->db->select('order_number')
            ->where('store_id', (int) $this->store['id'])
            ->where('payment_status', 'paid')
            ->order_by('paid_at', 'DESC')
            ->limit(1)
            ->get('orders')->row_array();

        return $this->output
            ->set_content_type('application/json')
            ->set_output(json_encode(array(
                'ok'       => TRUE,
                'belum'    => (object) $belum,          // {order_id: jumlah}
                // Semua percakapan toko, termasuk tanya sebelum beli.
                'total'    => $this->chat_model->belum_dibaca_toko_total($this->store['id']),
                'menunggu' => array_column($menunggu, 'id'),
                'perlu'    => count($menunggu),
                'terbaru'  => $terbaru ? $terbaru['order_number'] : NULL,
            )));
    }
}
