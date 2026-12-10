<!-- application/views/v_order_done.php -->
<?php
$lunas   = ($order['payment_status'] === 'paid');
$bisa_bayar = in_array($order['payment_status'], array('unpaid', 'failed'), TRUE)
    && $order['order_status'] !== 'cancelled';
$url_bayar  = site_url('payment/pay/' . $order['order_number'] . '/' . $order['access_token']);
$proses     = ! empty($toko['waktu_proses_hari']) ? max(1, (int) $toko['waktu_proses_hari']) : 1;
$link    = site_url('checkout/done/' . $order['order_number'] . '/' . $order['access_token']);
$pesanWa = rawurlencode('Halo, saya mau tanya pesanan ' . $order['order_number']);
?>

<div class="hero hero-page">
  <div class="container">
    <div class="row">
      <div class="col-lg-12">
        <div class="intro-excerpt text-center">
          <h1>Pesanan diterima</h1>
        </div>
      </div>
    </div>
  </div>
</div>

<div class="untree_co-section before-footer-section">
  <div class="container">
    <div class="row justify-content-center">
      <div class="col-lg-8">

        <?php $this->load->view('parts/auth_pesan'); ?>

        <div class="form-card text-center">
          <p class="hint mb-1">Nomor pesanan</p>
          <p class="order-number"><?= html_escape($order['order_number']) ?></p>

          <p class="mb-4">
            <span class="badge-status <?= $lunas ? 'is-ok' : 'is-wait' ?>">
              <?= label_bayar($order['payment_status']) ?>
            </span>
            <span class="badge-status"><?= label_status($order['order_status']) ?></span>
          </p>

          <?php $this->load->view('parts/order_info_tambahan'); ?>

          <?php if ($order['order_status'] === 'cancelled'): ?>
            <p>Pesanan ini dibatalkan.</p>

          <?php elseif ($lunas): ?>
            <?php if ($order['order_status'] === 'pending' || $order['order_status'] === 'confirmed' || $order['order_status'] === 'preparing'): ?>
              <p>Pembayaran diterima. Penjual memproses pesananmu dalam
                <strong><?= $proses ?> hari kerja</strong>, lalu mengirimnya.</p>
            <?php elseif ($order['order_status'] === 'delivering'): ?>
              <p>Pesananmu sedang dikirim<?= $order['courier'] ? ' lewat <strong>' . html_escape($order['courier']) . '</strong>' : '' ?>.</p>
              <?php $this->load->view('parts/lacak_resi', array('lacak' => isset($lacak) ? $lacak : NULL)); ?>
              <!-- Konfirmasi dari pembeli yang menutup transaksi. POST, bukan
                   tautan - tautan bisa terpicu tanpa sengaja oleh pratinjau
                   tautan di aplikasi chat. -->
              <?= form_open('checkout/terima/' . $order['order_number'] . '/' . $order['access_token']) ?>
                <button type="submit" class="btn btn-primary mt-2"
                        onclick="return confirm('Pesanan sudah sampai dan sesuai?');">Pesanan sudah diterima</button>
              <?= form_close() ?>
            <?php else: ?>
              <p>Pesanan selesai. Terima kasih sudah belanja dari UMKM lokal!</p>
              <!-- Ajakan mengulas muncul tepat saat pesanan selesai - saat
                   ingatan pembeli tentang barangnya masih segar. -->
              <?php if ( ! empty($sisa_ulasan)): ?>
                <a href="<?= site_url('ulasan/tulis/' . $order['order_number'] . '/' . $order['access_token']) ?>"
                   class="btn btn-primary mt-2">Beri ulasan</a>
              <?php else: ?>
                <a href="<?= site_url('ulasan/tulis/' . $order['order_number'] . '/' . $order['access_token']) ?>"
                   class="btn btn-black-hover-outline mt-2">Lihat ulasanmu</a>
              <?php endif; ?>
            <?php endif; ?>

            <?php if (! empty($refund)): ?>
              <?php
                $label_refund = array(
                  'diminta'   => array('Pengembalian dana sedang ditinjau penjual.', 'is-wait'),
                  'disetujui' => array('Pengembalian disetujui. Dana ditransfer admin dalam beberapa hari kerja.', 'is-ok'),
                  'ditolak'   => array('Pengembalian ditolak penjual.', 'is-error'),
                  'selesai'   => array('Dana sudah dikembalikan.', 'is-ok'),
                );
                $r = $label_refund[$refund['status']];
              ?>
              <p class="refund-status <?= $r[1] ?>">
                <?= html_escape($r[0]) ?>
                <?php if ($refund['catatan_penjual']): ?>
                  <em><?= html_escape($refund['catatan_penjual']) ?></em>
                <?php endif; ?>
              </p>

            <?php elseif (! empty($bisa_refund)): ?>
              <!-- Hanya muncul untuk pesanan yang sudah dibayar dan belum
                   selesai. Setelah barang diterima, keluhan diselesaikan
                   lewat chat dulu - bukan langsung menuntut uang kembali. -->
              <details class="refund-ajukan">
                <summary>Ajukan pengembalian dana</summary>
                <?= form_open('checkout/refund/' . $order['order_number'] . '/' . $order['access_token']) ?>
                  <label class="form-label" for="alasanRefund">Ceritakan masalahnya</label>
                  <textarea id="alasanRefund" name="alasan" class="form-control" rows="3"
                            minlength="10" maxlength="500" required
                            placeholder="Contoh: barang tidak sesuai pesanan, atau penjual tidak bisa dihubungi selama 3 hari."></textarea>
                  <p class="hint">
                    Penjual yang meninjau permintaan ini. Kalau disetujui, dana
                    dikembalikan admin lewat transfer.
                  </p>
                  <button type="submit" class="btn btn-black-hover-outline btn-sm">Kirim permintaan</button>
                <?= form_close() ?>
              </details>
            <?php endif; ?>

            <!-- Pintasan ke halaman lacak: nomor pesanan dan nomor HP sudah
                 terisi, jadi pembeli tidak perlu mengetik ulang. -->
            <?= form_open('track/cari') ?>
            <input type="hidden" name="order_number" value="<?= html_escape($order['order_number']) ?>">
            <input type="hidden" name="phone" value="<?= html_escape($order['recipient_phone']) ?>">
            <button type="submit" class="btn btn-black-hover-outline w-100 mt-3">Lacak pesanan</button>
            <?= form_close() ?>

          <?php else: ?>
            <p>Pembayaran belum kami terima. Kalau kamu sudah membayar, status
              akan berubah otomatis dalam beberapa menit.</p>
            <p class="pantau" id="statusPantau" aria-live="polite"></p>
            <?php if ($bisa_bayar): ?>
              <!-- Tampil untuk SEMUA pesanan yang belum lunas, termasuk yang
                   pembuatan invoice-nya gagal. Dulu hanya muncul kalau invoice
                   pernah berhasil dibuat - pesanan yang gagal jadi buntu, dan
                   karena itulah keranjang dulu terpaksa tidak dikosongkan.
                   Payment::pay membuat ulang invoice-nya sendiri. -->
              <a href="<?= $url_bayar ?>" class="btn btn-primary mt-2">Bayar sekarang</a>

              <!-- Membatalkan hanya mungkin sebelum dibayar. Sesudahnya ada
                   uang yang harus dikembalikan, dan itu lewat penjual. -->
              <?= form_open('checkout/batal/' . $order['order_number'] . '/' . $order['access_token'],
                            array('class' => 'batal-form')) ?>
                <button type="submit" class="link-btn"
                        onclick="return confirm('Batalkan pesanan ini? Tindakan ini tidak bisa dibatalkan.');">
                  Batalkan pesanan
                </button>
              <?= form_close() ?>
            <?php endif; ?>
          <?php endif; ?>
        </div>

        <?php $this->load->view('parts/order_sengketa'); ?>

        <div class="form-card">
          <h3 class="form-card-title">Pengiriman</h3>
          <table class="detail-table">
            <tr>
              <td>Penerima</td>
              <td><?= html_escape($order['recipient_name']) ?></td>
            </tr>
            <tr>
              <td>Alamat</td>
              <td><?= nl2br(html_escape($order['recipient_address'])) ?>,
                <?= html_escape($order['recipient_city']) ?></td>
            </tr>
            <?php if ($order['courier'] || $order['tracking_number']): ?>
              <tr>
                <td>Kurir</td>
                <td><?= html_escape($order['courier'] ?: '-') ?><?= $order['tracking_number'] ? ' &middot; resi ' . html_escape($order['tracking_number']) : '' ?></td>
              </tr>
            <?php endif; ?>
            <?php if ($order['recipient_notes']): ?>
              <tr>
                <td>Catatan untuk penjual</td>
                <td><?= html_escape($order['recipient_notes']) ?></td>
              </tr>
            <?php endif; ?>
          </table>
          <?php $this->load->view('parts/catatan_pembeli', array('order' => $order, 'judul_catatan' => 'Catatan pesananmu')); ?>
        </div>

        <div class="form-card">
          <h3 class="form-card-title">Rincian</h3>
          <?php foreach ($items as $it): ?>
            <div class="summary-item">
              <span>
                <?= html_escape($it['product_name']) ?>
                <?php if ($it['variant_name']): ?><em><?= html_escape($it['variant_name']) ?></em><?php endif; ?>
                <?php if ($it['addons']): ?>
                  <em><?php
                      $n = array();
                      foreach ($it['addons'] as $a) {
                        $n[] = $a['name'];
                      }
                      echo html_escape(implode(', ', $n));
                      ?></em>
                <?php endif; ?>
                <em><?= (int) $it['qty'] ?> &times; <?= rupiah($it['unit_price']) ?></em>
              </span>
              <strong><?= rupiah($it['line_total']) ?></strong>
            </div>
            <?php $this->load->view('parts/jawaban_item', array('it' => $it)); ?>
          <?php endforeach; ?>

          <div class="summary-row mt-3"><span>Subtotal</span><strong><?= rupiah($order['subtotal']) ?></strong></div>
          <div class="summary-row"><span>Ongkos kirim</span><strong><?= rupiah($order['shipping_fee']) ?></strong></div>
          <?php foreach (array('diskon_toko' => 'Voucher toko', 'diskon_platform' => 'Voucher platform', 'subsidi_ongkir' => 'Subsidi ongkir') as $kol => $lbl): ?>
            <?php if ( ! empty($order[$kol])): ?>
              <div class="summary-row is-potongan"><span><?= $lbl ?><?= $kol === 'diskon_toko' && $order['voucher_toko'] ? ' (' . html_escape($order['voucher_toko']) . ')' : '' ?><?= $kol === 'diskon_platform' && $order['voucher_platform'] ? ' (' . html_escape($order['voucher_platform']) . ')' : '' ?></span><strong>&minus;<?= rupiah($order[$kol]) ?></strong></div>
            <?php endif; ?>
          <?php endforeach; ?>
          <div class="summary-row summary-total"><span>Total</span><strong><?= rupiah($order['total']) ?></strong></div>
          <?php if ( ! empty($order['dp_jumlah'])): ?>
            <div class="summary-row"><span>Uang muka (DP)</span><strong><?= rupiah($order['dp_jumlah']) ?></strong></div>
            <div class="summary-row"><span>Sisa <?= empty($order['lunas_at']) ? 'yang harus dilunasi' : '(sudah lunas)' ?></span><strong><?= rupiah($order['total'] - $order['dp_jumlah']) ?></strong></div>
          <?php endif; ?>
        </div>

        <!-- Guest tidak punya akun, jadi link ini SATU-SATUNYA cara mereka
             kembali ke halaman ini. Ditampilkan besar dan bisa disalin. -->
        <div class="form-card">
          <h3 class="form-card-title">Simpan link ini</h3>
          <p class="hint mb-2">Untuk memeriksa status pesanan kapan saja, tanpa perlu login.</p>
          <div class="copy-row">
            <input type="text" class="form-control" id="trackLink" value="<?= html_escape($link) ?>" readonly>
            <button type="button" class="btn btn-black-hover-outline" id="btnCopy">Salin</button>
          </div>
          <p class="hint mt-3">
            Atau buka <a href="<?= site_url('track') ?>">halaman lacak</a> dan masukkan
            nomor pesanan bersama nomor WhatsApp kamu.
          </p>
        </div>

        <div class="text-center">
          <?php if (toko_anonim()): ?>
            <!-- Mode toko anonim: tanpa WhatsApp toko, bertanya lewat chat pesanan. -->
            <a href="<?= site_url('chat/' . $order['order_number'] . '/' . $order['access_token']) ?>" class="btn btn-primary">
              Tanya penjual lewat chat
            </a>
          <?php elseif ($whatsapp): ?>
          <a href="https://wa.me/<?= $whatsapp ?>?text=<?= $pesanWa ?>" class="btn btn-primary">
            Tanya lewat WhatsApp
          </a>
          <?php endif; ?>
          <a href="<?= site_url('shop') ?>" class="btn btn-black-hover-outline">Belanja lagi</a>
        </div>

      </div>
    </div>
  </div>
</div>

<?php if (! $lunas && $bisa_bayar): ?>
  <!-- Pembeli yang kembali ke halaman ini setelah membayar akan melihat
     statusnya berubah sendiri, tanpa perlu menekan muat ulang. -->
  <script>
    window.PAY_STATUS = {
      url: '<?= site_url('payment/status/' . $order['order_number'] . '/' . $order['access_token']) ?>',
      awal: 3,
      akhir: 12,
      maks: 300
    };
  </script>
  <script src="<?= aset('assets/js/payment-status.js') ?>"></script>
<?php endif; ?>


<?php $this->load->view('v_chat_widget', array('order' => $order)); ?>

<script>
  document.getElementById('btnCopy').addEventListener('click', function() {
    var f = document.getElementById('trackLink');
    f.select();
    f.setSelectionRange(0, 99999);
    try {
      if (navigator.clipboard) {
        navigator.clipboard.writeText(f.value);
      } else {
        document.execCommand('copy');
      }
      this.textContent = 'Tersalin';
      var b = this;
      setTimeout(function() {
        b.textContent = 'Salin';
      }, 2000);
    } catch (e) {
      alert('Salin manual: ' + f.value);
    }
  });
</script>