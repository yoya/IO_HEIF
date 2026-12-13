<?php

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/HEIF.php';
}

$options = getopt("f:");

if ((isset($options['f']) === false) || (is_readable($options['f']) === false)) {
    fprintf(STDERR, "Usage: php heiffromhevc.php -f <hevc_file> [-h]\n");
    fprintf(STDERR, "ex) php heiffromhevc.php -f test.hevc\n");
    exit(1);
}

$filename = $options['f'];
$hevcdata = file_get_contents($filename);

$heif = new IO_HEIF();
try {
    $heif->fromHEVC($hevcdata);
    echo $heif->build();
} catch (Exception $e) {
    fprintf(STDERR, "ERROR: heiffromhevc: %s: %s\n", $filename, $e->getMessage());
    exit (1);
}
