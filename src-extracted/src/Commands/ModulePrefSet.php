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

class ModulePrefSet extends Command
{
    public function __construct(App $app)
    {
        parent::__construct($app, 'module-pref-set');
        $this->setDescription('Set a module preference value');
        $this->addOperand(new Operand('module', Operand::REQUIRED));
        $this->addOperand(new Operand('name', Operand::REQUIRED));
        $this->addOperand(new Operand('value', Operand::REQUIRED));
    }

    public function handle()
    {
        $moduleName = $this->getOperand('module')->getValue();
        $name = $this->getOperand('name')->getValue();
        $value = $this->getOperand('value')->getValue();

        $mod = \cms_utils::get_module($moduleName);
        if (!$mod) {
            throw new \RuntimeException("Module '$moduleName' not found or not loaded");
        }

        $mod->SetPreference($name, $value);
        echo "Set '$name' for module '$moduleName'\n";
    }
}
