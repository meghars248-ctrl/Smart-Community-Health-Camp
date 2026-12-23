<?php // CLI only: php tests/race.php CAMP_ID  (run in 3 terminals at once)
if (PHP_SAPI !== 'cli') exit;
require __DIR__.'/../includes/db.php'; require __DIR__.'/../includes/tokens.php';
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
for ($i=0;$i<50;$i++) {
  [, $tok] = register_patient($pdo, (int)$argv[1], ['name'=>'Test '.bin2hex(random_bytes(4)),'age'=>30,'gender'=>'Female','phone'=>'9000000000'], 'On-spot');
  echo "$tok ";
}
