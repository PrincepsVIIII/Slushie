<?php // Each page supplies the database-backed $moneyContext before rendering.
$moneyAssetPath = str_contains($_SERVER['SCRIPT_NAME'] ?? '', '/frontend/') ? '' : 'frontend/';
?>
<script id="money-context" type="application/json"><?= json_encode($moneyContext ?? null, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) ?></script>
<script type="module" src="<?= $moneyAssetPath ?>money.js"></script>
