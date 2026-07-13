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

class ContentCreate extends Command
{
    public function __construct(App $app)
    {
        parent::__construct($app, 'content-create');
        $this->setDescription('Create a new content page');
        $this->addOperand(new Operand('title', Operand::REQUIRED));
        $this->addOption(Option::Create('p', 'parent', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Parent page alias or ID (default: root)'));
        $this->addOption(Option::Create('a', 'alias', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Page alias (auto-generated from title if not specified)'));
        $this->addOption(Option::Create('T', 'template', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Template name (default: site default template)'));
        $this->addOption(Option::Create('t', 'type', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Content type (default: content)'));
        $this->addOption(Option::Create('c', 'content', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Page content (content_en block)'));
        $this->addOption(Option::Create('f', 'file', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Read page content from file'));
        $this->addOption(Option::Create('m', 'menutext', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Menu text (defaults to title)'));
        $this->addOption(Option::Create('I', 'inactive')
            ->setDescription('Create page as inactive'));
        $this->addOption(Option::Create('M', 'hide-from-menu')
            ->setDescription('Hide from menu'));
    }

    public function handle()
    {
        $db = $this->getDb();
        $title = $this->getOperand('title')->getValue();
        $parent = $this->getOption('parent')->getValue();
        $alias = $this->getOption('alias')->getValue();
        $template = $this->getOption('template')->getValue();
        $type = $this->getOption('type')->getValue() ?: 'content';
        $content = $this->getOption('content')->getValue();
        $file = $this->getOption('file')->getValue();
        $menutext = $this->getOption('menutext')->getValue();
        $inactive = $this->getOption('inactive')->getValue();
        $hide_menu = $this->getOption('hide-from-menu')->getValue();

        // Resolve parent ID
        $parent_id = -1;
        if ($parent) {
            if (is_numeric($parent)) {
                $parent_id = (int)$parent;
            } else {
                $parent_id = $db->GetOne(
                    'SELECT content_id FROM ' . CMS_DB_PREFIX . 'content WHERE content_alias = ?',
                    [$parent]
                );
                if (!$parent_id) throw new \RuntimeException("Parent page '$parent' not found");
            }
        }

        // Resolve template
        $template_id = null;
        if ($template) {
            $template_id = $db->GetOne(
                'SELECT id FROM ' . CMS_DB_PREFIX . 'layout_templates WHERE name = ?',
                [$template]
            );
            if (!$template_id) throw new \RuntimeException("Template '$template' not found");
        } else {
            // Get the default template for pages
            $type_id = $db->GetOne(
                "SELECT id FROM " . CMS_DB_PREFIX . "layout_tpl_type WHERE originator = '__CORE__' AND name = 'page'"
            );
            if ($type_id) {
                $template_id = $db->GetOne(
                    'SELECT id FROM ' . CMS_DB_PREFIX . 'layout_templates WHERE type_id = ? AND type_dflt = 1',
                    [$type_id]
                );
            }
            if (!$template_id) {
                throw new \RuntimeException("No default page template found. Specify --template");
            }
        }

        // Read content from file if specified
        if ($file) {
            if (!is_file($file) || !is_readable($file)) {
                throw new \RuntimeException("Cannot read file '$file'");
            }
            $content = file_get_contents($file);
        }

        // Create the content object
        $contentops = \ContentOperations::get_instance();
        $obj = $contentops->CreateNewContent($type);
        if (!$obj) throw new \RuntimeException("Unknown content type '$type'");

        $obj->SetName($title);
        $obj->SetParentId($parent_id);
        $obj->SetTemplateId($template_id);
        $obj->SetOwner(1); // admin user
        $obj->SetActive($inactive ? false : true);
        $obj->SetShowInMenu($hide_menu ? false : true);
        $obj->SetMenuText($menutext ?: $title);

        if ($alias) {
            $obj->SetAlias($alias, false);
        } else {
            $obj->SetAlias(null, true); // auto-generate
        }

        if ($content) {
            $obj->SetPropertyValue('content_en', $content);
        }

        $obj->Save();

        $new_id = $obj->Id();
        if (!$new_id || $new_id < 1) {
            throw new \RuntimeException("Failed to create page");
        }

        echo "Created page '$title' (ID: $new_id, alias: " . $obj->Alias() . ")\n";
    }
}
