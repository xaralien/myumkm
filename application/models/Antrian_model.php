<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * Antrian_model - jumlah hal yang menunggu tindakan admin, untuk tanda
 * merah di menu panel. Tiap angka satu COUNT berindeks; tabel yang belum
 * ada (migrasi belum dijalankan) dihitung 0.
 */
class Antrian_model extends CI_Model {

    /** @return array url menu => jumlah */
    public function admin()
    {
        static $hasil = NULL;
        if ($hasil !== NULL) {
            return $hasil;
        }

        $this->load->model('toko_model');
        $toko_menunggu = $this->toko_model->ada_status()
            ? array('status_toko' => 'menunggu')
            : array('is_active' => 0);

        return $hasil = array(
            'admin/stores?status=menunggu'         => $this->hitung('stores', $toko_menunggu),
            'admin/verifikasi'                     => $this->hitung('store_documents', array('status' => 'menunggu')),
            'admin/moderasi?saring=dilaporkan'     => $this->hitung('laporan', array('status' => 'baru', 'jenis' => 'produk')),
            'admin/moderasi/ulasan?saring=dilaporkan' => $this->hitung('laporan', array('status' => 'baru', 'jenis' => 'ulasan')),
            'admin/sengketa'                       => $this->hitung('sengketa', array('status' => array('terbuka', 'ditinjau'))),
            // Refund yang sudah disetujui penjual: admin yang mengembalikan uangnya.
            'admin/keuangan/refund?status=disetujui' => $this->hitung('refunds', array('status' => 'disetujui')),
            // Pencairan yang dibuat tapi belum ditandai sudah ditransfer.
            'admin/keuangan'                       => $this->hitung('payouts', array('status' => 'diproses')),
        );
    }

    protected function hitung($tabel, array $where)
    {
        if ( ! $this->db->table_exists($tabel)) {
            return 0;
        }
        foreach ($where as $k => $v) {
            is_array($v) ? $this->db->where_in($k, $v) : $this->db->where($k, $v);
        }
        return (int) $this->db->count_all_results($tabel);
    }
}
