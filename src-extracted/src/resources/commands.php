<?php

$nameWidth = 0;
$screenWidth = defined('COLUMNS') ? COLUMNS : (@getenv('COLUMNS') ?: (@exec('tput cols 2>/dev/null') ?: 90));
$screenWidth = min([ isset($maxWidth) ? $maxWidth : 120, $screenWidth ]);
$put_line = function( $row ) use ( $screenWidth, $nameWidth ) {
    while (mb_strlen($row) > $screenWidth) {
        $p = strrpos(substr($row, 0, $screenWidth), ' ');
        echo substr($row, 0, $p) . PHP_EOL;
        $row = sprintf('  %s  %s', str_repeat(' ', $nameWidth), substr($row, $p + 1));
    }

    echo $row . PHP_EOL;
};

echo PHP_EOL . 'Commands:' . PHP_EOL;

$put_line("  * Some of the commands listed below may be instantiated by a CMSMS module, their availability can be installation dependant.");

$data      = [];
foreach ($commands as $command) {
    if (strlen($command->getName()) > $nameWidth) {
        $nameWidth = strlen($command->getName());
    }

    $desc = $command->getShortDescription();
    if( !$desc ) $desc = $command->getDescription();
    $data[] = [
        $command->getName(),
        $desc
    ];
}
usort( $data, function( $a, $b ) {
        return strcasecmp($a[0],$b[0]);
    });

foreach ($data as $dataRow) {
    $row = sprintf('  % -' . $nameWidth . 's  %s', $dataRow[0], $dataRow[1]);

    while (mb_strlen($row) > $screenWidth) {
        $p = strrpos(substr($row, 0, $screenWidth), ' ');
        echo substr($row, 0, $p) . PHP_EOL;
        $row = sprintf('  %s  %s', str_repeat(' ', $nameWidth), substr($row, $p + 1));
    }

    echo $row . PHP_EOL;
}
