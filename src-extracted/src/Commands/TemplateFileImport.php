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

class TemplateFileImport extends Command
{
    public function __construct(App $app)
    {
        parent::__construct($app, 'template-file-import');
        $this->setDescription('Import template(s) from file-based assets/templates/ back into database');
        $this->addOperand(new Operand('name', Operand::OPTIONAL));
        $this->addOption(Option::Create('a', 'all')
            ->setDescription('Import all templates that have files on disk'));
        $this->addOption(Option::Create('k', 'keep')
            ->setDescription('Keep the file on disk after import (default: delete)'));
    }

    public function handle()
    {
        $db = $this->getDb();
        $name = $this->getOperand('name')->getValue();
        $all = $this->getOption('all')->getValue();
        $keep = $this->getOption('keep')->getValue();

        if (!$name && !$all) {
            throw new \RuntimeException("Specify a template name or --all");
        }

        $templates = [];

        if ($name) {
            try {
                $tpl = \CmsLayoutTemplate::load($name);
            } catch (\Exception $e) {
                $tpl = null;
            }
            if (!$tpl) throw new \RuntimeException("Template '$name' not found");
            if (!$tpl->has_content_file()) {
                throw new \RuntimeException("Template '$name' has no file on disk");
            }
            $templates[] = $tpl;
        } else {
            // Find all templates that have content files
            $ids = $db->GetCol('SELECT id FROM ' . CMS_DB_PREFIX . 'layout_templates ORDER BY name');
            if (!empty($ids)) {
                foreach ($ids as $id) {
                    $tpl = \CmsLayoutTemplate::load($id);
                    if ($tpl->has_content_file()) {
                        $templates[] = $tpl;
                    }
                }
            }
            if (empty($templates)) {
                echo "No templates have files on disk\n";
                return;
            }
        }

        $imported = 0;
        foreach ($templates as $tpl) {
            $fn = $tpl->get_content_filename();
            if (!is_file($fn) || !is_readable($fn)) continue;

            $data = file_get_contents($fn);
            $tpl->set_content($data);
            $tpl->save();

            if (!$keep) {
                unlink($fn);
                echo $tpl->get_name() . " <- " . basename($fn) . " (file removed)\n";
            } else {
                echo $tpl->get_name() . " <- " . basename($fn) . " (file kept)\n";
            }
            $imported++;
        }

        echo "Imported $imported template(s)\n";
    }
}
