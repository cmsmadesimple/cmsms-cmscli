<?php
namespace CMSMS\CLI\Commands;

use \CMSMS\CLI\App;
use \CMSMS\CLI\GetOptExt\Command;
use \CMSMS\CLI\GetOptExt\Option;
use \CMSMS\CLI\GetOptExt\GetOpt;
use \GetOpt\Operand;

class DbImport extends Command
{
    public function __construct( App $app )
    {
        parent::__construct( $app, 'db-import', false );
        $this->addOption( Option::create(null,'file', GetOpt::REQUIRED_ARGUMENT )->setDescription('Specify a file to read from, otherwise STDIN is assumed.') );
    }

    public function getShortDescription()
    {
        return 'Import an SQL file into an existing database';
    }

    public function getLongDescription()
    {
        return <<<EOT
This command will execute the commands in the specified SQL file (stdin is assumed) against the current CMSMS database.
Warning: This is a destructive operation.  You may corrupt an existing CMSMS installation with this command.  Make sure you have a backup first.
EOT;
    }

    protected function create_defaults_file( array $config )
    {
        $fname = tempnam( $this->getApp()->get_temp_dir(), '._' );
        $fh = fopen( $fname, 'w' );
        fprintf($fh,"[client]\n");
        fprintf($fh,"host=%s\n",$config['db_hostname']);
        fprintf($fh,"user=%s\n",$config['db_username']);
        fprintf($fh,"password=%s\n",$config['db_password']);
        fprintf($fh,"database=%s\n",$config['db_name']);
        fclose($fh);
        return $fname;
    }

    public function handle()
    {
        // here we're going to read the config file manually because it may have been reset
        // with a DbReset command.
        $root = $this->getApp()->get_cms_root();
        if( !is_dir($root) ) throw new \RuntimeException("CMSMS Root dir ".$root.' does not exist');
        if( !is_file( "$root/config.php") )  throw new \RuntimeException("Could not find a CMSMS config file");

        // may have already been included.
        include( "$root/config.php" );
        if( !isset($config['db_hostname']) || !$config['db_hostname'] ) throw new \RuntimeException('Invalid config information');
        if( !isset($config['db_username']) || !$config['db_username'] ) throw new \RuntimeException('Invalid config information');
        if( !isset($config['db_password']) || !$config['db_password'] ) throw new \RuntimeException('Invalid config information');


        $dflts_file = $this->create_defaults_file( $config );
        $cmd = sprintf("mysql --defaults-file=$dflts_file");

        $infile = 'php://stdin';
        if( ($file = $this->getOption('file')->getValue() ) ) {
            if( !is_file( $file) ) throw new \RuntimeException('File not found: '.$file);
            $infile = $file;
        } else {
            if( ftell(STDIN) === FALSE ) throw new \RuntimeException('No input provided');
        }

        $descs = [
            0 => [ 'file', $infile, 'r' ],
            1 => [ 'file', 'php://stdout', 'w' ],
            2 => [ 'file', 'php://stderr', 'w' ],
            ];

        $proc = proc_open( $cmd, $descs, $pipes );
        if( is_resource($proc) ) {
            proc_close($proc);
        }

        unlink($dflts_file);
    }
} // class