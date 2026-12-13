<?php

// Keep PHP diagnostics out of the binary HEIC stream.
if (ini_get('display_errors')) {
    ini_set('display_errors', 'stderr');
}

if (is_readable('vendor/autoload.php')) {
    require 'vendor/autoload.php';
} else {
    require_once 'IO/HEIF.php';
}

$options = getopt("f:");

if (! isset($options['f']) || ! is_string($options['f']) ||
    ! is_readable($options['f']) || is_dir($options['f'])) {
    fprintf(STDERR, "Usage: php heiffromhevc.php -f <hevc_file>\n");
    fprintf(STDERR, "ex) php heiffromhevc.php -f test.hevc\n");
    exit(1);
}

$filename = $options['f'];
$hevcdata = file_get_contents($filename);
if ($hevcdata === false) {
    fprintf(STDERR, "ERROR: heiffromhevc: cannot read %s\n", $filename);
    exit(1);
}

$heif = new IO_HEIF();
try {
    $heif->fromHEVC($hevcdata);
    echo $heif->build();
} catch (Exception $e) {
    fprintf(STDERR, "ERROR: heiffromhevc: %s: %s\n", $filename, $e->getMessage());
    exit (1);
}
