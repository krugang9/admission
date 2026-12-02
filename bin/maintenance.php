<?php
declare(strict_types=1);require __DIR__.'/../app/bootstrap.php';if(PHP_SAPI!=='cli')exit(1);
foreach(['rate_limits','idempotency_keys'] as $t){$s=q("DELETE FROM $t WHERE expires_at<UTC_TIMESTAMP() LIMIT 10000");echo "$t: ".$s->rowCount()." removed\n";}
