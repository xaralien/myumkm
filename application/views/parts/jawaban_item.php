<?php
/* Jawaban pembeli untuk produk custom (order_items.jawaban).
   Diperlukan: $it (baris order_items dari Order_model::items). */
if ( ! empty($it['jawaban'])): ?>
  <dl class="jawaban-item">
    <?php foreach ($it['jawaban'] as $jw): if ( ! is_array($jw)) { continue; } ?>
      <dt><?= html_escape(isset($jw['t']) ? $jw['t'] : '') ?></dt>
      <dd><?= nl2br(html_escape(isset($jw['j']) ? $jw['j'] : '')) ?></dd>
    <?php endforeach; ?>
  </dl>
<?php endif; ?>
