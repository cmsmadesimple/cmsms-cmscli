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

class ModulePrefGet extends Command
{
    public function __construct(App $app)
    {
        parent::__construct($app, 'module-pref-get');
        $this->setDescription('Get a module preference value');
        $this->addOperand(new Operand('module', Operand::REQUIRED));
        $this->addOperand(new Operand('name', Operand::OPTIONAL));
        $this->addOption(Option::Create('l', 'list')
            ->setDescription('List all preference names for this module'));
        $this->addOption(Option::Create('s', 'search', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Search module preference names by pattern'));
    }

    public function handle()
    {
        $moduleName = $this->getOperand('module')->getValue();
        $name = $this->getOperand('name')->getValue();
        $list = $this->getOption('list')->getValue();
        $search = $this->getOption('search')->getValue();

        $mod = \cms_utils::get_module($moduleName);
        if (!$mod) {
            throw new \RuntimeException("Module '$moduleName' not found or not loaded");
        }

        $db = $this->getDb();
        $prefix = $moduleName . '_mapi_pref_';

        if ($list) {
            $names = $db->GetCol(
                'SELECT sitepref_name FROM ' . CMS_DB_PREFIX . 'siteprefs WHERE sitepref_name LIKE ? ORDER BY sitepref_name',
                [$prefix . '%']
            );
            if (empty($names)) {
                echo "No preferences found for module '$moduleName'\n";
                return;
            }
            $prefixLen = strlen($prefix);
            foreach ($names as $n) {
                echo substr($n, $prefixLen) . "\n";
            }
            return;
        }

        if ($search) {
            $rows = $db->GetArray(
                'SELECT sitepref_name, sitepref_value FROM ' . CMS_DB_PREFIX . 'siteprefs WHERE sitepref_name LIKE ? ORDER BY sitepref_name',
                [$prefix . '%' . $search . '%']
            );
            if (empty($rows)) {
                echo "No preferences matching '$search' for module '$moduleName'\n";
                return;
            }
            $prefixLen = strlen($prefix);
            $fmt = "%-40s %s\n";
            echo sprintf($fmt, 'Name', 'Value');
            echo sprintf($fmt, '----', '-----');
            foreach ($rows as $row) {
                $shortName = substr($row['sitepref_name'], $prefixLen);
                $val = $row['sitepref_value'];
                if (mb_strlen($val) > 60) $val = mb_substr($val, 0, 57) . '...';
                echo sprintf($fmt, $shortName, $val);
            }
            return;
        }

        if (!$name) {
            throw new \RuntimeException("Specify a preference name, --list, or --search");
        }

        $value = $mod->GetPreference($name, '__NOTFOUND__');
        if ($value === '__NOTFOUND__') {
            throw new \RuntimeException("Preference '$name' not found for module '$moduleName'");
        }

        echo $value . "\n";
    }
}
