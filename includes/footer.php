<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<?php foreach ($scripts ?? [] as $src): ?>
<script src="<?= e($src) ?>?v=<?= (int) @filemtime(__DIR__ . "/../" . $src) ?>"></script>
<?php endforeach; ?>
</body>

</html>
