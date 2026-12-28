<?php
echo "cURL: " . (function_exists('curl_init') ? 'Enabled' : 'Disabled') . "<br>";
echo "exec/shell_exec: " . (function_exists('shell_exec') ? 'Enabled' : 'Disabled') . "<br>";
echo "Imagick: " . (extension_loaded('imagick') ? 'Enabled' : 'Disabled') . "<br>";

if (function_exists('shell_exec')) {
    echo "Tesseract: " . (trim(shell_exec('which tesseract')) ?: 'Not installed') . "<br>";
    echo "pdftotext: " . (trim(shell_exec('which pdftotext')) ?: 'Not installed') . "<br>";
}
?>