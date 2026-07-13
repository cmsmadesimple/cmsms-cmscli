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

class DesignExport extends Command
{
    public function __construct(App $app)
    {
        parent::__construct($app, 'design-export');
        $this->setDescription('Export a design to XML');
        $this->addOperand(Operand::create('name', Operand::REQUIRED));
        $this->addOption(Option::Create('f', 'file', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Write XML to file'));
    }

    public function handle()
    {
        $name = $this->getOperand('name')->getValue();
        $file = $this->getOption('file')->getValue();

        try {
            $design = \CmsLayoutCollection::load($name);
        } catch (\Exception $e) {
            $design = null;
        }
        if (!$design) {
            throw new \RuntimeException("Design '$name' not found");
        }

        $exporter_file = $this->getApp()->get_cms_root() . '/modules/DesignManager/lib/class.dm_design_exporter.php';
        if (!is_file($exporter_file)) {
            throw new \RuntimeException("DesignManager exporter class not found");
        }
        require_once $exporter_file;

        $exporter = new \dm_design_exporter($design);
        $xml = $exporter->get_xml();

        if ($file) {
            if (file_put_contents($file, $xml) === false) {
                throw new \RuntimeException("Cannot write to file '$file'");
            }
        } else {
            echo $xml;
        }
    }
}
