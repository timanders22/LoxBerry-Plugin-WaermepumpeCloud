<?php
/* Angaben fuer den Healthcheck (bin/healthcheck, gesund.php). */
return array(
    'name' => 'Wärmepumpe Cloud',
    'bibliothek' => 'htmlauth/wp_lib.php',
    'lage' => 'wp_gesund_lage',
    'vorher' => function () { wp_nur_lesen(true); },
    'takt' => array('cron.01min'),
    'konfig' => array('waermepumpe.json' => '.backup.waermepumpe.json', 'geheim.json' => '.backup.geheim.json'),
);
