<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Govee',
    'bibliothek' => 'html/gv_lib.php',
    'lage' => 'gv_gesund_lage',
    'takt' => array('cron.01min'),
    'konfig' => array('govee.json' => '.backup.json'),
);
