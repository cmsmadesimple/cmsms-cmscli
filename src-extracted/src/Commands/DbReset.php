<?php
namespace CMSMS\CLI\Commands;

use \CMSMS\CLI\App;
use \CMSMS\CLI\GetOptExt\Command;
use \CMSMS\CLI\GetOptExt\Option;
use \CMSMS\CLI\GetOptExt\GetOpt;
use \GetOpt\Operand;

class DBReset extends Command
{
    public function __construct( App $app )
    {
        parent::__construct( $app, 'db-reset', false );
        $this->addOption( Option::Create('f','full')->setDescription('Reset the whole database (all tables), not just the ones using the cmsms db prefix') );
    }

    public function getShortDescription()
    {
        return 'Drop tables from a CMSMS databse';
    }

    public function getLongDescription()
    {
        return <<<EOT
This command will drop all cmsms related tables from the database specified in the config file.  It is useful when restoring a site from a backup as it will set the database back to an empty state as far as CMSMS is concerned.
WARNING:  This is a descructive operation, and afterwards your CMSMS site will be broken until such time as a valid database import is performed.
EOT;
    }

    protected function get_config()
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
        return $config;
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

    protected function get_tables($defaults_file, array $config, $full)
    {
        $fname = tempnam( $this->getApp()->get_temp_dir(), '._' );
        $fh = fopen( $fname, 'w' );
        fprintf($fh,"/* cmscli::db-reset command mysql script */\n\n");
        if( $full || !$config['db_prefix']) {
            fprintf($fh,"SHOW TABLES;\n");
        }
        else {
            fprintf($fh,"SHOW TABLES LIKE '%s'\n",$config['db_prefix'].'%' );
        };
        fclose($fh);

        $cmd = sprintf("mysql --defaults-file=%s < %s",$defaults_file,$fname);
        exec( $cmd, $out, $return_var );
        unlink( $fname );
        if( $return_var != 0 ) throw new \RuntimeException('Could get a valid table list');
        if( !count($out) ) throw new \RuntimeException('Could get a valid table list');

        $tmp = strtolower( $out[0] );
        if( startswith( $tmp, 'tables_in' ) ) $out = array_slice($out,1);

        return $out;
    }

    public function remove_tables( $dflts_file, array $tables )
    {
        $fname = tempnam( $this->getApp()->get_temp_dir(), '._' );
        $fh = fopen( $fname, 'w' );
        fprintf($fh,"/* cmscli::db-reset command mysql script */\n\n");
        fprintf($fh,"SET FOREIGN_KEY_CHECKS = 0;\n");
        foreach( $tables as $table ) {
            fprintf($fh,"DROP TABLE IF EXISTS %s;\n",$table);
        }
        fclose( $fh );

        $cmd = sprintf("mysql --defaults-file=%s < %s",$dflts_file,$fname);
        exec( $cmd, $out, $return_var );
        unlink( $fname );
        if( $return_var != 0 ) throw new \RuntimeException('Problem occurred dropping tables');
    }

    public function handle()
    {
        $full = $this->getOption('full')->getValue();

        // get the config
        $config = $this->get_config();

        // create a defaults file
        $dflts_file = $this->create_defaults_file( $config );

        // get the database tables
        $tables = $this->get_tables( $dflts_file, $config, $full );

        // remove the database tables
        $this->remove_tables( $dflts_file, $tables );

        // remove the defaults file.
        unlink( $dflts_file );

        // and done.
    }
}