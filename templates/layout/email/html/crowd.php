<?php
/**
 * @var \Cake\View\View $this
 * @var string $subject
 */
use function Cake\Core\h;

?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title><?= h($subject ?? '') ?></title>
</head>
<body style="margin:0;padding:24px;background:#f3f4f6;font-family:system-ui,-apple-system,'Segoe UI',Roboto,Arial,sans-serif;color:#1f2937;">
    <div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:8px;padding:32px;">
        <?= $this->fetch('content') ?>
    </div>
</body>
</html>
