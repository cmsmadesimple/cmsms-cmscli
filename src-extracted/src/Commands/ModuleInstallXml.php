<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
namespace CMSMS\CLI\Commands;

use \CMSMS\CLI\App;
use \CMSMS\CLI\GetOptExt\Command;
use \CMSMS\CLI\GetOptExt\Option;
use \CMSMS\CLI\GetOptExt\GetOpt;
use \GetOpt\Operand;

class ModuleInstallXml extends Command
{
    public function __construct( App $app )
    {
        parent::__construct( $app, 'module-install-xml' );
        $this->setDescription('Install a module from a local XML package file');
        $this->addOperand( new Operand( 'file', Operand::REQUIRED ) );
    }

    public function handle()
    {
        $xml_file = $this->getOperand('file')->getValue();
        $cms_root = $this->getApp()->get_cms_root();

        // Resolve relative paths against CMS root
        if (!is_file($xml_file)) {
            $try = $cms_root . '/' . $xml_file;
            if (is_file($try)) {
                $xml_file = $try;
            } else {
                throw new \RuntimeException("XML package file not found: $xml_file");
            }
        }

        $xml_file = realpath($xml_file);

        // Extract the module name from the XML package
        $module_name = $this->getModuleNameFromXml($xml_file);
        if (!$module_name) {
            throw new \RuntimeException("Could not determine module name from XML package");
        }

        $modops = \ModuleOperations::get_instance();

        // Check if already installed before extracting
        $info = $modops->GetAllModuleInfo();
        if (isset($info[$module_name]) && $info[$module_name]['status'] === 'installed') {
            throw new \RuntimeException("Module '$module_name' is already installed. Use module-upgrade to upgrade.");
        }

        // Expand XML package into modules/ directory
        echo "Extracting $module_name from XML package...\n";
        $modops->ExpandXMLPackage($xml_file, 1);

        // Verify the module directory was created
        $module_dir = $cms_root . '/modules/' . $module_name;
        if (!is_dir($module_dir)) {
            throw new \RuntimeException("Extraction failed: module directory '$module_name' was not created");
        }

        // Install the module
        $result = $modops->InstallModule($module_name);
        if (is_array($result) && !$result[0]) {
            throw new \RuntimeException($result[1] ?? 'Unknown installation error');
        }

        $mod = \cms_utils::get_module($module_name);
        $version = $mod ? $mod->GetVersion() : 'unknown';
        echo "Module '$module_name' v$version installed successfully.\n";
    }

    private function getModuleNameFromXml($xml_file)
    {
        // Read the beginning of the file to find the module name
        $fp = fopen($xml_file, 'r');
        if (!$fp) return null;

        $header = fread($fp, 4096);
        fclose($fp);

        // XML packages have <name>ModuleName</name> near the top
        if (preg_match('/<name><!\[CDATA\[(.*?)\]\]><\/name>/s', $header, $m)) {
            return trim($m[1]);
        }
        if (preg_match('/<name>(.*?)<\/name>/s', $header, $m)) {
            return trim($m[1]);
        }

        return null;
    }
}
