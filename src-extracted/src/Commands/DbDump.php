<?php
namespace CMSMS\CLI\Commands;

use \CMSMS\CLI\App;
use \CMSMS\CLI\GetOptExt\Command;
use \CMSMS\CLI\GetOptExt\Option;
use \CMSMS\CLI\GetOptExt\GetOpt;
use \GetOpt\Operand;

class DbDump extends Command
{
    public function __construct( App $app )
    {
        parent::__construct( $app, 'db-dump' );
        $this->addOption( Option::Create('f','full')->setDescription('Dump the full database, not just the tables beginning with the CMSMS db prefix'));
        $this->addOption( Option::Create('F','file', GetOpt::REQUIRED_ARGUMENT )->setDescription('Specify the output filename..') );
    }

    public function getShortDescription()
    {
        return 'Generate a mysql dump of your CMSMS install';
    }

    public function getLongDescription()
    {
        return <<<EOT
This command will generate a mysqldump of your CMSMS database, and output it in the specified file.  The default behavior is to
dump the output to stdout.
EOT;
    }

    public function handle()
    {
        $full = $this->getOption('full')->getValue();
        $file = $this->getOption('file')->getValue();

        $config = \cms_config::get_instance();
        $tables = null;
        if( !$full ) {
            $prefix = $config['db_prefix'];
            if( !$prefix ) {
                $full = true;
            }
            else {
                $sql = 'SHOW TABLES LIKE ?';
                $db = \CmsApp::get_instance()->GetDb();
                $tables = $db->GetCol( $sql, [ $prefix.'%' ] );
            }
        }
        if( is_array($tables) ) $tables = implode(' ',$tables);

        $opts = ['--user=%username%', '--password=%password%', '--host=%host%' ];
        $from = ['%username%', '%password%', '%host%', '%dbname%', '%tables%' ];
        $to = [ $config['db_username'], $config['db_password'], $config['db_hostname'], $config['db_name'], $tables ];
        $cmd = "/usr/bin/env mysqldump ".implode(' ',$opts)." %dbname% %tables%";
        $cmd = str_replace($from,$to,$cmd);
        if( $file ) $cmd .= " >$file 2>/dev/null";
        else $cmd .= ' 2>&1';
        if( strlen($cmd) > 7 * 1024 ) throw new \RuntimeException("Table list too long... please use the --full option");

        if( $file ) {
            exec($cmd);
        }
        else {
            passthru($cmd);
        }
    }
}
