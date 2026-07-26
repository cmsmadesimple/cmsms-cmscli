<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
namespace CMSMS\CLI\Commands;

use \CMSMS\CLI\App;
use \CMSMS\CLI\CmsUtils;
use \CMSMS\CLI\GetOptExt\Command;
use \CMSMS\CLI\GetOptExt\Option;
use \CMSMS\CLI\GetOptExt\GetOpt;
use \GetOpt\Operand;

class ModuleRemove extends Command
{
    public function __construct( App $app )
    {
        parent::__construct( $app, 'module-purge' );
        $this->setDescription('Uninstall a module AND delete its files from disk (destructive)');
        $this->addOperand( new Operand( 'module', Operand::REQUIRED ) );
        $this->addOption( Option::Create('f', 'force')
            ->setDescription('Force removal even if other modules depend on this one') );
    }

    public function handle()
    {
        $module_name = $this->getOperand('module')->getValue();
        $force = $this->getOption('force')->getValue();

        $modops = \ModuleOperations::get_instance();
        $info = $modops->GetInstalledModuleInfo();
        $cms_root = $this->getApp()->get_cms_root();
        $module_dir = $cms_root . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . $module_name;

        if( !isset($info[$module_name]) ) {
            // Module not installed but directory might exist
            if (!is_dir($module_dir)) {
                throw new \RuntimeException("Module '$module_name' is not installed and directory not found");
            }
        } else {
            $mod_info = $info[$module_name];

            // Check for dependent modules
            if( !$force ) {
                $depends = CmsUtils::get_module_dependants( $module_name );
                if( count($depends) ) {
                    $list = implode(', ', $depends);
                    throw new \RuntimeException("Cannot remove '$module_name': other modules depend on it ($list). Use --force to override.");
                }
            }

            // Deactivate first if active
            if( !empty($mod_info['active']) ) {
                $modops->ActivateModule( $module_name, FALSE );
            }

            // Uninstall the module
            $result = $modops->UninstallModule( $module_name );
            if( is_array($result) && !$result[0] ) {
                throw new \RuntimeException("Failed to uninstall '$module_name': " . ($result[1] ?? 'unknown error'));
            }
        }

        // Delete the module directory
        if (is_dir($module_dir)) {
            $this->recursiveDelete($module_dir);
        }

        echo "Module '$module_name' purged (uninstalled and files deleted).\n";
    }

    private function recursiveDelete(string $dir): void
    {
        $items = scandir($dir);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') continue;
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if (is_dir($path)) {
                $this->recursiveDelete($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
