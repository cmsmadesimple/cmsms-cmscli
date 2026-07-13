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

class ContentEdit extends Command
{
    public function __construct(App $app)
    {
        parent::__construct($app, 'content-edit');
        $this->setDescription('Edit properties of a content page');
        $this->addOperand(new Operand('page', Operand::REQUIRED));
        $this->addOption(Option::Create(null, 'title', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Set page title'));
        $this->addOption(Option::Create('a', 'alias', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Set page alias'));
        $this->addOption(Option::Create('T', 'template', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Set template by name'));
        $this->addOption(Option::Create('p', 'parent', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Set parent page (alias or ID)'));
        $this->addOption(Option::Create('m', 'menutext', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Set menu text'));
        $this->addOption(Option::Create(null, 'active', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Set active state (1 or 0)'));
        $this->addOption(Option::Create(null, 'showinmenu', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Set show in menu (1 or 0)'));
        $this->addOption(Option::Create('c', 'content', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Set content_en value'));
        $this->addOption(Option::Create('f', 'file', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Read content from file'));
        $this->addOption(Option::Create('P', 'prop', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Set property in format name=value'));
    }

    public function handle()
    {
        $db = $this->getDb();
        $page = $this->getOperand('page')->getValue();

        // Load the content object
        $contentops = \ContentOperations::get_instance();
        if (is_numeric($page)) {
            $obj = $contentops->LoadContentFromId((int)$page, true);
        } else {
            $obj = $contentops->LoadContentFromAlias($page);
            if ($obj) {
                // Reload with properties
                $obj = $contentops->LoadContentFromId($obj->Id(), true);
            }
        }
        if (!$obj) throw new \RuntimeException("Page '$page' not found");

        $changes = 0;

        // Title
        $title = $this->getOption('title')->getValue();
        if ($title !== null) {
            $obj->SetName($title);
            $changes++;
        }

        // Alias
        $alias = $this->getOption('alias')->getValue();
        if ($alias !== null) {
            $obj->SetAlias($alias, false);
            $changes++;
        }

        // Template
        $template = $this->getOption('template')->getValue();
        if ($template !== null) {
            $tpl_id = $db->GetOne(
                'SELECT id FROM ' . CMS_DB_PREFIX . 'layout_templates WHERE name = ?',
                [$template]
            );
            if (!$tpl_id) throw new \RuntimeException("Template '$template' not found");
            $obj->SetTemplateId((int)$tpl_id);
            $changes++;
        }

        // Parent
        $parent = $this->getOption('parent')->getValue();
        if ($parent !== null) {
            if (is_numeric($parent)) {
                $parent_id = (int)$parent;
            } else {
                $parent_id = $db->GetOne(
                    'SELECT content_id FROM ' . CMS_DB_PREFIX . 'content WHERE content_alias = ?',
                    [$parent]
                );
                if (!$parent_id) throw new \RuntimeException("Parent '$parent' not found");
            }
            $obj->SetParentId($parent_id);
            $changes++;
        }

        // Menu text
        $menutext = $this->getOption('menutext')->getValue();
        if ($menutext !== null) {
            $obj->SetMenuText($menutext);
            $changes++;
        }

        // Active
        $active = $this->getOption('active')->getValue();
        if ($active !== null) {
            $obj->SetActive((bool)(int)$active);
            $changes++;
        }

        // Show in menu
        $showinmenu = $this->getOption('showinmenu')->getValue();
        if ($showinmenu !== null) {
            $obj->SetShowInMenu((bool)(int)$showinmenu);
            $changes++;
        }

        // Content from --content or --file
        $content = $this->getOption('content')->getValue();
        $file = $this->getOption('file')->getValue();
        if ($file !== null) {
            if (!is_file($file) || !is_readable($file)) {
                throw new \RuntimeException("Cannot read file '$file'");
            }
            $content = file_get_contents($file);
        }
        if ($content !== null) {
            $obj->SetPropertyValue('content_en', $content);
            $changes++;
        }

        // Custom property
        $prop = $this->getOption('prop')->getValue();
        if ($prop !== null) {
            $eq = strpos($prop, '=');
            if ($eq === false) throw new \RuntimeException("--prop must be in format name=value");
            $pname = substr($prop, 0, $eq);
            $pval = substr($prop, $eq + 1);
            $obj->SetPropertyValue($pname, $pval);
            $changes++;
        }

        if ($changes == 0) {
            throw new \RuntimeException("No changes specified. Use --help for options.");
        }

        $obj->Save();
        echo "Updated page '" . $obj->Alias() . "' ($changes change(s))\n";
    }
}
