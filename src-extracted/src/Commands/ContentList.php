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

class ContentList extends Command
{
    public function __construct(App $app)
    {
        parent::__construct($app, 'content-list');
        $this->setDescription('List content pages');
        $this->addOption(Option::Create('b', 'brief')
            ->setDescription('Output only page aliases'));
        $this->addOption(Option::Create('D', 'design', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Filter by design name'));
        $this->addOption(Option::Create('p', 'parent', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Show children of this page (alias or ID)'));
        $this->addOption(Option::Create('T', 'template', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Filter by template name'));
        $this->addOption(Option::Create('t', 'type', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Filter by content type (content, pagelink, separator, etc.)'));
        $this->addOption(Option::Create('a', 'active')
            ->setDescription('Show only active pages'));
        $this->addOption(Option::Create('i', 'inactive')
            ->setDescription('Show only inactive pages'));
        $this->addOption(Option::Create('H', 'hierarchy', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Filter by hierarchy prefix'));
        $this->addOption(Option::Create('m', 'show-in-menu')
            ->setDescription('Show only pages marked show in menu'));
    }

    public function handle()
    {
        $db = $this->getDb();
        $brief = $this->getOption('brief')->getValue();
        $design_filter = $this->getOption('design')->getValue();
        $parent_filter = $this->getOption('parent')->getValue();
        $template_filter = $this->getOption('template')->getValue();
        $type_filter = $this->getOption('type')->getValue();
        $active_filter = $this->getOption('active')->getValue();
        $inactive_filter = $this->getOption('inactive')->getValue();
        $hierarchy_filter = $this->getOption('hierarchy')->getValue();
        $menu_filter = $this->getOption('show-in-menu')->getValue();

        // Build query
        $where = [];
        $params = [];

        // Parent filter: resolve alias to ID if not numeric
        if ($parent_filter) {
            if (!is_numeric($parent_filter)) {
                $pid = $db->GetOne('SELECT content_id FROM ' . CMS_DB_PREFIX . 'content WHERE content_alias = ?', [$parent_filter]);
                if (!$pid) throw new \RuntimeException("Parent page '$parent_filter' not found");
                $parent_filter = (int)$pid;
            }
            $where[] = 'c.parent_id = ?';
            $params[] = (int)$parent_filter;
        }

        // Hierarchy prefix filter
        if ($hierarchy_filter) {
            $where[] = 'c.hierarchy LIKE ?';
            $params[] = $hierarchy_filter . '%';
        }

        // Type filter
        if ($type_filter) {
            $where[] = 'c.type = ?';
            $params[] = $type_filter;
        }

        // Active/inactive filter
        if ($active_filter) {
            $where[] = 'c.active = 1';
        } elseif ($inactive_filter) {
            $where[] = 'c.active = 0';
        }

        // Show in menu filter
        if ($menu_filter) {
            $where[] = 'c.show_in_menu = 1';
        }

        // Template filter: resolve name to ID
        $template_id = null;
        if ($template_filter) {
            $template_id = $db->GetOne('SELECT id FROM ' . CMS_DB_PREFIX . 'layout_templates WHERE name = ?', [$template_filter]);
            if (!$template_id) throw new \RuntimeException("Template '$template_filter' not found");
            $where[] = 'c.template_id = ?';
            $params[] = (int)$template_id;
        }

        // Design filter: get template IDs associated with that design
        if ($design_filter) {
            $design_id = $db->GetOne('SELECT id FROM ' . CMS_DB_PREFIX . 'layout_designs WHERE name = ?', [$design_filter]);
            if (!$design_id) throw new \RuntimeException("Design '$design_filter' not found");
            $tpl_ids = $db->GetCol('SELECT tpl_id FROM ' . CMS_DB_PREFIX . 'layout_design_tplassoc WHERE design_id = ?', [$design_id]);
            if (empty($tpl_ids)) {
                return; // no templates in this design, no pages to show
            }
            $placeholders = implode(',', array_fill(0, count($tpl_ids), '?'));
            $where[] = "c.template_id IN ($placeholders)";
            $params = array_merge($params, $tpl_ids);
        }

        $sql = 'SELECT c.content_id, c.content_name, c.content_alias, c.type, c.template_id, c.hierarchy, c.active, c.parent_id FROM ' . CMS_DB_PREFIX . 'content c';
        if (!empty($where)) {
            $sql .= ' WHERE ' . implode(' AND ', $where);
        }
        $sql .= ' ORDER BY c.hierarchy';

        $rows = $db->GetArray($sql, $params);
        if (empty($rows)) return;

        if ($brief) {
            foreach ($rows as $row) {
                echo $row['content_alias'] . "\n";
            }
            return;
        }

        // Build template name cache
        $tpl_ids_used = array_unique(array_filter(array_column($rows, 'template_id'), function($v) { return $v > 0; }));
        $tpl_names = [];
        if (!empty($tpl_ids_used)) {
            $placeholders = implode(',', array_fill(0, count($tpl_ids_used), '?'));
            $tpl_rows = $db->GetArray("SELECT id, name FROM " . CMS_DB_PREFIX . "layout_templates WHERE id IN ($placeholders)", array_values($tpl_ids_used));
            foreach ($tpl_rows as $tr) {
                $tpl_names[$tr['id']] = $tr['name'];
            }
        }

        // Tabular output
        $fmt = "%-5s %-25s %-30s %-15s %-25s %-15s %-6s\n";
        echo sprintf($fmt, 'ID', 'Alias', 'Name', 'Type', 'Template', 'Hierarchy', 'Active');
        echo sprintf($fmt, '--', '-----', '----', '----', '--------', '---------', '------');
        foreach ($rows as $row) {
            $tpl_name = isset($tpl_names[$row['template_id']]) ? $tpl_names[$row['template_id']] : '(none)';
            $name = $row['content_name'];
            if (mb_strlen($name) > 30) $name = mb_substr($name, 0, 27) . '...';
            if (mb_strlen($tpl_name) > 25) $tpl_name = mb_substr($tpl_name, 0, 22) . '...';
            echo sprintf($fmt,
                $row['content_id'],
                $row['content_alias'],
                $name,
                $row['type'],
                $tpl_name,
                $row['hierarchy'],
                $row['active'] ? 'Yes' : 'No'
            );
        }
    }
}
