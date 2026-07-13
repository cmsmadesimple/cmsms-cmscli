<?php
namespace CMSMS\CLI\Commands;

use \CMSMS\CLI\App;
use \CMSMS\CLI\GetOptExt\Command;
use \CMSMS\CLI\GetOptExt\Option;
use \CMSMS\CLI\GetOptExt\GetOpt;
use \GetOpt\Operand;

class CmsmsDownloadLatest extends Command
{
    const URL = 'http://dev.cmsmadesimple.org/download_cmsms.php';

    public function __construct( App $app )
    {
        parent::__construct( $app, 'cmsms-download', false );
        $this->setDescription('Download the latest CMSMS installation assistant');
        $this->addOption( Option::Create('e','expanded')->setDescription('Download the expanded version') );
        $this->addOption( Option::Create('x','extract')->setDescription('Expand the downloaded file (unzip/untar)') );
        $this->addOption( Option::Create('Z','use-unzip')->setDescription('use unzip (shell command) instead of PharData class to extract files') );
        $this->addOperand( new Operand('filename') );
    }

    private function extractZip( $infile, $outdir, $zip )
    {
        $zip = (bool) $zip;
        if( $zip ) {
            $cmd = "unzip -oq $infile -d $outdir";
            $ret = shell_exec( $cmd );
        } else {
            $phardata = new \PharData( $infile );
            $phardata->extractTo( $outdir );
        }
    }

    public function handle()
    {
        $extract = $this->getOption('extract')->getValue();
        $expanded = $this->getOption('expanded')->getValue();
        $dest_filename = $this->GetOperand('filename')->getValue();
        $usezip = (bool) $this->getOption('use-unzip')->getValue();

        $orig_filename = null;
        $HandleHeaderLine = function( $curl, $header_line ) use (&$orig_filename) {
            $parts = explode(':',$header_line);
            if( count($parts) == 2 && $parts[0] == 'X-CMSMS-FILENAME' ) $orig_filename = trim($parts[1]);
            return strlen($header_line);
        };

        $url = self::URL;
        if( $expanded ) {
            $url .= '?expanded=1';
        }

        $dir = getcwd();
        $tmpfile = tempnam( $dir, 'cmsms_' );
        unlink( $tmpfile );
        $tmpfile .= '.zip';
        $fp = fopen( $tmpfile, 'w+' );
        $ch = curl_init(str_replace(" ","%20",$url));
        curl_setopt($ch, CURLOPT_TIMEOUT, 50);
        // write curl response to file
        curl_setopt($ch, CURLOPT_FILE, $fp);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, $HandleHeaderLine );
        // get curl response
        curl_exec($ch);
        curl_close($ch);
        fclose($fp);

        try {
            if( $extract ) {
                if( $expanded ) {
                    $destdir = "$dir/cmsms_install";
                    if( is_dir( $destdir) ) $res = recursive_remove( $destdir );

                    $this->extractZip( $tmpfile, $destdir, $usezip );
                    echo "Extracted expanded CMSMS installation assistant to $dir\n";
                    unlink( $tmpfile );
                }
                else {
                    // expand the thing to this directory
                    $this->extractZip( $tmpfile, $dir, $usezip );
                    echo "Extracted CMSMS installation assistant to $dir\n";
                    unlink( $tmpfile );

                    $filename = pathinfo( basename( $orig_filename ), PATHINFO_FILENAME ).'.php';
                    $phpfile = $dir.'/'.$filename;
                    if( is_file( $phpfile ) && $dest_filename ) {
                        rename( $phpfile, "{$dir}/{$dest_filename}" );
                    }
                }
            }
            else if( is_file($tmpfile) ) {
                $dest_file = $tmpfile;
                if( $orig_filename ) {
                    $dest_file = $dir.'/'.basename($orig_filename);
                }
                if( $dest_filename ) $dest_file = $dest_filename;
                if( is_file( $dest_file ) && $dest_file !== $tmpfile ) unlink($dest_file);
                if( $dest_file !== $tmpfile ) rename( $tmpfile, $dest_file );
                echo "Downloaded CMSMS to $dest_file\n";
            }
            return;
        }
        catch( \Exception $e ) {
            if( is_file( $tmpfile ) ) unlink( $tmpfile );
            throw $e;
        }
    }
}
