<?php
namespace CMSMS\CLI;
use \CMSMS\CLI\GetOptExt\GetOpt;
use \CMSMS\CLI\GetOptExt\Command;
use \CMSMS\CLI\GetOptExt\Option;

class App
{
    const VERSION = '2.0.3';
    const MIN_CMS_VERSION = '2.2.14';

    private $_getopt;
    private $_cmsroot;
    private $_havecmsms;
    private $_db;

    public function __construct()
    {
        $this->_getopt = new GetOpt;
        $this->_getopt->getHelp()->setCommandsTemplate(__DIR__.'/resources/commands.php');
    }

    protected function add_std_options( GetOpt &$getopt )
    {
        // global options and commands
        $opt = new Option('d','dir', GetOpt::REQUIRED_ARGUMENT );
        $opt->setDescription('Specify the CMSMS installation directory, instead of assuming the current working directory');
        $getopt->addOption( $opt );

        $opt = new Option('h','help');
        $opt->setDescription('Get this help');
        $getopt->addOption( $opt );

        $opt = new Option('n','nopermcheck');
        $opt->setDescription('Skip permissions and ownership checks');
        $getopt->addOption( $opt );

        $opt = new Option(null,'usestderr');
        $opt->setDescription('Output error messages to stderr.  This utility normally outputs error messages to stdout so that stderr can be redirected to /dev/null and therefore generate clean output even with older versions of cmsms');
        $getopt->addOption( $opt );

        $opt = new Option('V','version');
        $opt->setDescription('Display the version of this app');
        $getopt->addOption( $opt );
    }

    protected function load_commands( GetOpt &$getopt )
    {
        $endswith = function( $a, $b ) {
            return ( substr( $a, strlen($a) - strlen($b) ) == $b );
        };

        // we should just look in the directory.
        $dir = __DIR__.'/Commands';
        if( ($phar = \Phar::running()) ) $dir = $phar.'/src/Commands';

        foreach( new \DirectoryIterator( $dir ) as $info ) {
            if( $info->isDot() ) continue;
            $bn = basename( $info->getFilename() );
            if( !$endswith( $bn, '.php') ) continue;
            $bn = substr($bn,0,-4);
            $classname = 'CMSMS\\CLI\\Commands\\'.$bn;

            require_once( $info->getPathname() );
            if( !class_exists( $classname ) ) throw new \Exception("Could not get command from ".$file);
            $cmd = new $classname( $this );
            if( !$cmd instanceof Command ) throw new \Exception("$classname is not a valid command");
            $getopt->addCommand( $cmd );
        }

        $this->load_module_commands( $getopt );
    }

    protected function get_script_name()
    {
        return $this->_getopt->get(GetOpt::SETTING_SCRIPT_NAME);
    }

    protected function load_module_commands( GetOpt &$getopt )
    {
        if( ! $this->_cmsroot ) return;
        if( ! $this->_havecmsms ) return;

        $ops = \ModuleOperations::get_instance();
        $modules = $ops->get_modules_with_capability('clicommands');
        if( !$modules ) return;

        foreach( $modules as $module ) {
            $mod_obj = \cms_utils::get_module($module);
            if( !$mod_obj ) continue;

            $commands = $mod_obj->get_cli_commands( $this );
            if( !$commands ) continue;

            foreach( $commands as $cmd ) {
                if( ! $cmd instanceof \CMSMS\CLI\GetOptExt\Command ) continue;
                $getopt->addCommand( $cmd );
            }
        }
    }

    protected function is_cmsms_root( $dir )
    {
        // test if this directory is a CMSMS root directory.
        if( !is_file( "$dir/lib/include.php" ) ) return FALSE;
        if( !is_file( "$dir/lib/version.php" ) ) return FALSE;
        if( !is_dir( "$dir/lib/lang" ) ) return FALSE;
        return TRUE;
    }

    protected function is_valid_cmsms_root( $dir )
    {
        include_once( "$dir/lib/version.php" );
        if( !defined('CMS_VERSION_NAME') || !defined('CMS_VERSION') || !defined('CMS_SCHEMA_VERSION') ) return FALSE;

        // now check compatibility.
        if( version_compare( CMS_VERSION, self::MIN_CMS_VERSION) < 0 ) return FALSE;
        return TRUE;
    }

    public function connect_to_cmsms()
    {
        try {
            $dir = $this->_cmsroot;
            if( !$dir ) return;
            //chdir($dir);
            set_error_handler(function($errno, $errstr, $errfile, $errline) {
                if ($errno === E_DEPRECATED || $errno === E_USER_DEPRECATED) return true;
                return false;
            });
            include_once( "$dir/lib/include.php" );

            // todo: check for the CmsApp class.
            $this->_db = \CmsApp::get_instance()->GetDb();
            if( !is_object($this->_db) ) throw new \RuntimeException('Could not connect to the CMSMS installation');
            $sql = 'SELECT * FROM '.CMS_DB_PREFIX.'version';
            $tmp = $this->_db->GetRow( $sql );
            if( !is_array($tmp) ) throw new \RuntimeException('Could not connect to the CMSMS installation');
            $this->_havecmsms = true;
        }
        catch( \LogicException $e ) {
            throw new \LogicException($e->GetMessage(). PHP_EOL .'Are you running '.$this->get_script_name().' on the proper host?');
        }
        catch( \Exception $e ) {
            // ignore.
            // print_r( $e ); die();
        }
    }

    public function have_cmsms()
    {
        return $this->_havecmsms;
    }

    public function get_cms_root()
    {
        return $this->_cmsroot;
    }

    public function get_temp_dir()
    {
        // throws an exception if we cannot find a suitable temp dir.
        $tmpdir = ini_get('upload_tmp_dir');
        if( $tmpdir && is_dir($tmpdir) && is_writable($tmpdir) ) return $tmpdir;
        if( function_exists('sys_get_tmp_dir') ) $tmpdir = rtrim(sys_get_temp_dir().'\\/');
        if( $tmpdir && is_dir($tmpdir) && is_writable($tmpdir) ) return $tmpdir;
        $tmpdir = getenv('TMPDIR');
        if( $tmpdir && is_dir($tmpdir) && is_writable($tmpdir) ) return $tmpdir;
        $tmpdir = '/tmp';
        if( $tmpdir && is_dir($tmpdir) && is_writable($tmpdir) ) return $tmpdir;
        throw new \RuntimeException('Could not determine a temporary directory');
    }

    public function run()
    {
        $usestderr = $nopermcheck = $wanthelp = $dir = null;
        try {
            if( php_sapi_name() != 'cli' ) throw new \RuntimeException('This script can only be executed from the CLI');
            //if( geteuid() == 0 ) fprintf(STDERR,"WARNING: For security purposes, and to ensure that files are not created with improper permissions, This script should never be ran as root\n");

            try {
                $getopt = new GetOpt;
                $getopt->set(GetOpt::SETTING_STRICT_OPTIONS, false);
                // adds commands that are not dependant upon a cmsms install.
                $cmd = new Commands\About( $this );
                $getopt->addCommand( $cmd );

                $cmd = new Commands\CmsmsLatestVersion( $this );
                $getopt->addCommand( $cmd );

                $cmd = new Commands\CmsmsDownloadLatest($this);
                $getopt->addCommand( $cmd );

                $this->add_std_options( $getopt );
                $getopt->process();

                $usestderr = $getopt->getOption('usestderr');
                if( $getopt->getOption('version') ) {
                    echo self::VERSION."\n";
                    exit(0);
                }
                $wanthelp = $getopt->getOption('help');

                if( !$wanthelp && ($command = $getopt->getCommand()) ) {
                    $out = call_user_func( $command->getHandler(), $this );
                    echo $out;
                    exit;
                }

                $dir = $getopt->getOption( 'dir' );
            }
            catch( \GetOpt\ArgumentException\Unexpected $e ) {
                // ignore this error.
            }

            try {
                // make sure we have a valid directory.
                if( !$dir ) $dir = getcwd();
                $rdir = realpath($dir);

                if( !$rdir ) throw new \RuntimeException("$dir is not a valid CMSMS installation.  See the --help option for more information.");
                if( !$this->is_cmsms_root( $rdir ) ) throw new \RuntimeException("$dir is not a valid CMSMS installation.  Use the --help option for more information.");
                if( !$this->is_valid_cmsms_root( $rdir ) ) throw new \RuntimeException("$dir is not a compatible CMSMS installation.  CMSMS 2.2.2+ Is required");
                $this->_cmsroot = $rdir;
            }
            catch( \Exception $e ) {
                // ignore this.
            }

            $getopt = new GetOpt();
            try {
                $this->add_std_options( $getopt );
                $this->load_commands( $getopt );
                $getopt->process();
                $usestderr = $getopt->getOption('usestderr');
                $nopermcheck = $getopt->getOption('nopermcheck');
                $wanthelp = $getopt->getOption('help');
                $command = $getopt->getCommand();
            }
            catch( \GetOpt\ArgumentException\Missing $e ) {
                if( ! $wanthelp ) throw $e;
            }

            if( $wanthelp ) {
                $getopt->getHelp()->setCommandsTemplate(__DIR__.'/resources/commands.php');
                echo $getopt->getHelpText();
                exit();
            }

            if( !$nopermcheck && $this->_cmsroot ) {
                $owner = fileowner( $rdir.'/lib/include.php' );
                //if( $owner != posix_geteuid() ) throw new \RuntimeException('Your current user id is not the owner of the directory.');
                if( !is_writable( $rdir.'/tmp/cache') || !is_writable($rdir.'/tmp/templates_c/') ) {
                    throw new \RuntimeException("No write permission to important parts of the CMSMS installation.");
                }
                touch( $rdir.'/tmp/cache/__test__.dat' );
                $tmp_owner = fileowner( $rdir.'/tmp/cache/__test__.dat' );
                unlink( $rdir.'/tmp/cache/__test__.dat' );
                if( $owner !== $tmp_owner ) throw new \RuntimeException('Your current user id does not match the owner of the files in this directory');
            }

            if ( $wanthelp ) {
                // help is here, rather than above because module commands may be different depending on the directory.
                echo $this->_getopt->getHelpText();
                exit;
            }

            if( !$command ) throw new \Exception("type 'cmscli --help' for usage");
            if( $command->requiresCmsms() && !$this->_havecmsms ) {
                throw new \Exception('The command specifies requires a valid CMSMS installation');
            }

            // todo: process command.
            $out = call_user_func( $command->getHandler(), $this );
            echo $out;
        }
        catch( \Exception $e ) {
            $handle = 'php://stdout';
            if( $usestderr ) $handle = 'php://stderr';
            file_put_contents($handle, 'ERROR: '.$e->getMessage() . PHP_EOL);
            $code = max(1,$e->getCode());
            exit($code);
        }
    }
} // class
