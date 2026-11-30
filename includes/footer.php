</main>

<!-- Dialog konfirmasi "Apakah Anda yakin?" (dipakai semua form ber-atribut data-konfirmasi) -->
<div class="cfm" id="cfm" hidden>
  <div class="cfm-backdrop" data-cfm-batal></div>
  <div class="cfm-box" role="alertdialog" aria-modal="true" aria-labelledby="cfmJudul" aria-describedby="cfmPesan">
    <div class="cfm-icon" id="cfmIcon"><i class="bi bi-question-lg"></i></div>
    <h5 id="cfmJudul">Apakah Anda yakin?</h5>
    <p id="cfmPesan" class="text-muted mb-0"></p>
    <div class="cfm-actions">
      <button type="button" class="btn btn-light" data-cfm-batal>Batal</button>
      <button type="button" class="btn btn-brand" id="cfmYa">Ya</button>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="assets/app.js"></script>
<?= $extraScripts ?? '' ?>
</body>
</html>
