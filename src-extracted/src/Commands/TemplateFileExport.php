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

class TemplateFileExport extends Command
{
    public function __construct(App $app)
    {
        parent::__construct($app, 'template-file-export');
        $this->setDescription('Export template(s) to file-based editing in assets/templates/');
        $this->addOperand(new Operand('name', Operand::OPTIONAL));
        $this->addOption(Option::Create('a', 'all')
            ->setDescription('Export all templates'));
        $this->addOption(Option::Create('t', 'type', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Export all templates of this type (e.g. __CORE__::page)'));
        $this->addOption(Option::Create('m', 'module', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Export all templates for a module (e.g. News)'));
        $this->addOption(Option::Create('D', 'design', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Export all templates in this design'));
    }

    public function handle()
    {
        $db = $this->getDb();
        $name = $this->getOperand('name')->getValue();
        $all = $this->getOption('all')->getValue();
        $type_filter = $this->getOption('type')->getValue();
        $module_filter = $this->getOption('module')->getValue();
        $design_filter = $this->getOption('design')->getValue();

        if (!$name && !$all && !$type_filter && !$module_filter && !$design_filter) {
            throw new \RuntimeException("Specify a template name, --all, --type, --module, or --design");
        }

        $templates = [];

        if ($name) {
            try {
                $tpl = \CmsLayoutTemplate::load($name);
            } catch (\Exception $e) {
                $tpl = null;
            }
            if (!$tpl) throw new \RuntimeException("Template '$name' not found");
            $templates[] = $tpl;
        } else {
            // Build list of template IDs to export
            $where = [];
            $params = [];

            if ($type_filter) {
                // Parse originator::name format
                $parts = explode('::', $type_filter, 2);
                if (count($parts) == 2) {
                    $type_id = $db->GetOne(
                        'SELECT id FROM ' . CMS_DB_PREFIX . 'layout_tpl_type WHERE originator = ? AND name = ?',
                        [$parts[0], $parts[1]]
                    );
                } else {
                    $type_id = $db->GetOne(
                        'SELECT id FROM ' . CMS_DB_PREFIX . 'layout_tpl_type WHERE name = ?',
                        [$type_filter]
                    );
                }
                if (!$type_id) throw new \RuntimeException("Template type '$type_filter' not found");
                $where[] = 'type_id = ?';
                $params[] = (int)$type_id;
            }

            if ($module_filter) {
                // Get all type IDs for this originator (module)
                $type_ids = $db->GetCol(
                    'SELECT id FROM ' . CMS_DB_PREFIX . 'layout_tpl_type WHERE originator = ?',
                    [$module_filter]
                );
                if (empty($type_ids)) throw new \RuntimeException("No template types found for module '$module_filter'");
                $placeholders = implode(',', array_fill(0, count($type_ids), '?'));
                $where[] = "type_id IN ($placeholders)";
                $params = array_merge($params, $type_ids);
            }

            if ($design_filter) {
                $design_id = $db->GetOne(
                    'SELECT id FROM ' . CMS_DB_PREFIX . 'layout_designs WHERE name = ?',
                    [$design_filter]
                );
                if (!$design_id) throw new \RuntimeException("Design '$design_filter' not found");
                $tpl_ids = $db->GetCol(
                    'SELECT tpl_id FROM ' . CMS_DB_PREFIX . 'layout_design_tplassoc WHERE design_id = ?',
                    [$design_id]
                );
                if (empty($tpl_ids)) throw new \RuntimeException("No templates in design '$design_filter'");
                $placeholders = implode(',', array_fill(0, count($tpl_ids), '?'));
                $where[] = "id IN ($placeholders)";
                $params = array_merge($params, $tpl_ids);
            }

            $sql = 'SELECT id FROM ' . CMS_DB_PREFIX . 'layout_templates';
            if (!empty($where)) {
                $sql .= ' WHERE ' . implode(' AND ', $where);
            }
            $sql .= ' ORDER BY name';

            $ids = $db->GetCol($sql, $params);
            if (empty($ids)) throw new \RuntimeException("No templates found matching criteria");

            foreach ($ids as $id) {
                $templates[] = \CmsLayoutTemplate::load($id);
            }
        }

        // Check assets/templates directory
        $config = \cms_config::get_instance();
        $assets_dir = cms_join_path($config['assets_path'], 'templates');
        if (!is_dir($assets_dir)) {
            if (!mkdir($assets_dir, 0775, true)) {
                throw new \RuntimeException("Cannot create directory: $assets_dir");
            }
        }
        if (!is_writable($assets_dir)) {
            throw new \RuntimeException("Directory not writable: $assets_dir");
        }

        $exported = 0;
        $skipped = 0;
        foreach ($templates as $tpl) {
            $fn = $tpl->get_content_filename();
            if (is_file($fn)) {
                $skipped++;
                continue;
            }
            $content = $tpl->get_content();
            if (file_put_contents($fn, $content) === false) {
                throw new \RuntimeException("Failed to write: $fn");
            }
            $exported++;
            echo $tpl->get_name() . " -> " . basename($fn) . "\n";
        }

        if ($exported == 0 && $skipped > 0) {
            echo "All $skipped template(s) already have files on disk\n";
        } elseif ($skipped > 0) {
            echo "Exported $exported template(s), skipped $skipped (already on disk)\n";
        } else {
            echo "Exported $exported template(s)\n";
        }
    }
}
