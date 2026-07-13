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

class ContentGet extends Command
{
    public function __construct(App $app)
    {
        parent::__construct($app, 'content-get');
        $this->setDescription('Get a content page property value');
        $this->addOperand(new Operand('page', Operand::REQUIRED));
        $this->addOperand(new Operand('property', Operand::OPTIONAL));
        $this->addOption(Option::Create('l', 'list-props')
            ->setDescription('List available properties for the page'));
        $this->addOption(Option::Create('f', 'file', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Write output to file instead of stdout'));
        $this->addOption(Option::Create('s', 'smarty')
            ->setDescription('Process content through Smarty before output'));
    }

    public function getShortDescription()
    {
        return 'Get a content page property value';
    }

    public function getLongDescription()
    {
        return "Retrieve a property (content block) from a content page.\n\n"
            . "Usage:\n"
            . "  content-get <page> <property>       Output the property value\n"
            . "  content-get <page> --list-props     List available properties\n\n"
            . "The <page> argument can be a content alias or numeric ID.\n"
            . "Common properties: content_en, extra1, extra2, extra3, image, thumbnail, pagedata, design_id\n";
    }

    public function handle()
    {
        $db = $this->getDb();
        $page = $this->getOperand('page')->getValue();
        $property = $this->getOperand('property')->getValue();
        $list_props = $this->getOption('list-props')->getValue();
        $file = $this->getOption('file')->getValue();

        // Resolve page alias or ID
        if (is_numeric($page)) {
            $content_id = (int)$page;
            $exists = $db->GetOne('SELECT content_id FROM ' . CMS_DB_PREFIX . 'content WHERE content_id = ?', [$content_id]);
        } else {
            $content_id = $db->GetOne('SELECT content_id FROM ' . CMS_DB_PREFIX . 'content WHERE content_alias = ?', [$page]);
        }

        if (!$content_id) {
            throw new \RuntimeException("Page '$page' not found");
        }

        // List properties mode
        if ($list_props) {
            $props = $db->GetCol('SELECT prop_name FROM ' . CMS_DB_PREFIX . 'content_props WHERE content_id = ? ORDER BY prop_name', [$content_id]);
            if (empty($props)) {
                echo "No properties found for page '$page'\n";
                return;
            }
            foreach ($props as $prop) {
                echo $prop . "\n";
            }
            return;
        }

        // Property is required if not listing
        if (!$property) {
            $property = 'content_en';
        }

        // Get the property value
        $value = $db->GetOne(
            'SELECT content FROM ' . CMS_DB_PREFIX . 'content_props WHERE content_id = ? AND prop_name = ?',
            [$content_id, $property]
        );

        if ($value === false || $value === null) {
            throw new \RuntimeException("Property '$property' not found for page '$page'");
        }

        // Process through Smarty if requested
        $smarty_flag = $this->getOption('smarty')->getValue();
        if ($smarty_flag) {
            $smarty = \CmsApp::get_instance()->GetSmarty();
            $value = $smarty->fetch('string:' . $value);
        }

        // Output
        if ($file) {
            $bytes = file_put_contents($file, $value);
            if ($bytes === false) {
                throw new \RuntimeException("Failed to write to '$file'");
            }
            echo "Written $bytes bytes to $file\n";
        } else {
            echo $value;
            // Add trailing newline if content doesn't end with one
            if (strlen($value) > 0 && substr($value, -1) !== "\n") {
                echo "\n";
            }
        }
    }
}
