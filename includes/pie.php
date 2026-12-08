</main>

<footer class="text-center text-muted small py-3 no-imprimir">
  Aserradero Torres · <?= NEGOCIO_DOMICILIO ?> · Tel. <?= NEGOCIO_TELEFONO ?> ·
  <a href="aviso.php" class="text-muted">Aviso de privacidad</a>
</footer>

<?php if (!in_array($_SESSION["rol"] ?? "", ["Vendedor", "Administrador"])): ?>
  <!-- Botón flotante de WhatsApp (RF-13): abre un chat con el aserradero -->
  <a class="btn-whatsapp no-imprimir" target="_blank" rel="noopener"
     href="https://wa.me/<?= WHATSAPP ?>?text=<?= urlencode("Hola, quiero información sobre la madera de Aserradero Torres") ?>">
    WhatsApp
  </a>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
