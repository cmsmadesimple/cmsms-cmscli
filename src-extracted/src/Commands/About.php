<?php
namespace CMSMS\CLI\Commands;

use \CMSMS\CLI\App;
use \CMSMS\CLI\GetOptExt\Command;
use \CMSMS\CLI\GetOptExt\Option;
use \CMSMS\CLI\GetOptExt\GetOpt;
use \GetOpt\Operand;

class About extends Command
{
    public function __construct( App $app )
    {
        parent::__construct( $app, 'about', false );
        $this->setDescription('Display information about this utility, including installation and basic usage.');
    }

    public function handle()
    {
        $dir = null;
        $phar = \Phar::running();
        if( $phar ) {
            $dir = $phar;
        } else {
            $path = $_SERVER['SCRIPT_FILENAME'];
            $path = realpath( $path );
            $dir = dirname($path);
            if( substr( $dir, -4 ) == '/bin' ) $dir = dirname($dir);
        }
        $fn = $dir.'/doc/about.txt';
        $txt = file_get_contents( $fn );
        if( ! $txt ) throw new \LogicException("Internal: could not get about text at ".$fn);
        echo $txt;
    }
}