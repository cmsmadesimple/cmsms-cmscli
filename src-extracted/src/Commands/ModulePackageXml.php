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

class ModulePackageXml extends Command
{
    const MODULE_DTD_VERSION = '1.3';

    public function __construct(App $app)
    {
        parent::__construct($app, 'module-package-xml');
        $this->setDescription('Package an installed module into a CMSMS XML distribution file');
        $this->addOperand(new Operand('module', Operand::REQUIRED));
        $this->addOption(Option::Create('o', 'output', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Output directory for the XML file (default: current directory)'));
        $this->addOption(Option::Create('p', 'path', GetOpt::REQUIRED_ARGUMENT)
            ->setDescription('Path to module directory (if not in the standard modules/ location)'));
        $this->addOption(Option::Create(null, 'stdout')
            ->setDescription('Output XML to stdout instead of a file'));
    }

    public function handle()
    {
        $module_name = $this->getOperand('module')->getValue();
        $output_dir = $this->getOption('output')->getValue();
        $custom_path = $this->getOption('path')->getValue();
        $to_stdout = $this->getOption('stdout')->getValue();
        $cms_root = $this->getApp()->get_cms_root();

        // Determine module path
        if ($custom_path) {
            $module_dir = rtrim($custom_path, '/\\');
        } else {
            $module_dir = $cms_root . DIRECTORY_SEPARATOR . 'modules' . DIRECTORY_SEPARATOR . $module_name;
        }

        if (!is_dir($module_dir)) {
            throw new \RuntimeException("Module directory not found: {$module_dir}");
        }

        // Load module instance
        $modinstance = \cms_utils::get_module($module_name);
        if (!$modinstance) {
            throw new \RuntimeException("Could not load module '{$module_name}'. Is it installed and active?");
        }

        // Build file list respecting .distignore
        $exclude_patterns = $this->buildExcludePatterns($module_dir, $module_name);
        $files = $this->getFileList($module_dir, $exclude_patterns);

        // Generate XML
        $xml = $this->generateXml($modinstance, $module_dir, $files);

        // Output
        $version = $modinstance->GetVersion();
        $filename = "{$module_name}-{$version}.xml";

        if ($to_stdout) {
            echo $xml;
            return;
        }

        if (!$output_dir) {
            // Default: modules/ModuleName/releases/version/
            $output_dir = $module_dir . DIRECTORY_SEPARATOR . 'releases' . DIRECTORY_SEPARATOR . $version;
        }

        if (!is_dir($output_dir)) {
            if (!mkdir($output_dir, 0755, true)) {
                throw new \RuntimeException("Could not create output directory: {$output_dir}");
            }
        }

        $output_path = rtrim($output_dir, '/\\') . DIRECTORY_SEPARATOR . $filename;
        file_put_contents($output_path, $xml);

        $size = strlen($xml);
        $file_count = count($files);
        echo "XML package created: {$output_path}\n";
        echo "  Module: {$module_name} v{$version}\n";
        echo "  Size: " . $this->formatBytes($size) . "\n";
        echo "  Files: {$file_count}\n";
    }

    private function generateXml($modinstance, string $module_dir, array $files): string
    {
        $xml = '<?xml version="1.0" encoding="ISO-8859-1"?>';
        $xml .= "\n<!DOCTYPE module [\n";
        $xml .= "  <!ELEMENT module (dtdversion,name,version,description*,help*,about*,requires*,file+)>\n";
        $xml .= "  <!ELEMENT dtdversion (#PCDATA)>\n";
        $xml .= "  <!ELEMENT name (#PCDATA)>\n";
        $xml .= "  <!ELEMENT version (#PCDATA)>\n";
        $xml .= "  <!ELEMENT mincmsversion (#PCDATA)>\n";
        $xml .= "  <!ELEMENT description (#PCDATA)>\n";
        $xml .= "  <!ELEMENT help (#PCDATA)>\n";
        $xml .= "  <!ELEMENT about (#PCDATA)>\n";
        $xml .= "  <!ELEMENT requires (requiredname,requiredversion)>\n";
        $xml .= "  <!ELEMENT requiredname (#PCDATA)>\n";
        $xml .= "  <!ELEMENT requiredversion (#PCDATA)>\n";
        $xml .= "  <!ELEMENT file (filename,isdir,data)>\n";
        $xml .= "  <!ELEMENT filename (#PCDATA)>\n";
        $xml .= "  <!ELEMENT isdir (#PCDATA)>\n";
        $xml .= "  <!ELEMENT data (#PCDATA)>\n";
        $xml .= "]>\n";
        $xml .= "<module>\n";

        $xml .= "\t<dtdversion>" . self::MODULE_DTD_VERSION . "</dtdversion>\n";
        $xml .= "\t<name>" . $modinstance->GetName() . "</name>\n";
        $xml .= "\t<version>" . $modinstance->GetVersion() . "</version>\n";
        $xml .= "\t<mincmsversion>" . $modinstance->MinimumCMSVersion() . "</mincmsversion>\n";
        $xml .= "\t<help><![CDATA[" . base64_encode($modinstance->GetHelpPage()) . "]]></help>\n";
        $xml .= "\t<about><![CDATA[" . base64_encode($modinstance->GetAbout()) . "]]></about>\n";

        $desc = $modinstance->GetAdminDescription();
        if ($desc != '') {
            $xml .= "\t<description><![CDATA[" . $desc . "]]></description>\n";
        }

        $depends = $modinstance->GetDependencies();
        foreach ($depends as $key => $val) {
            $xml .= "\t<requires>\n";
            $xml .= "\t\t<requiredname>{$key}</requiredname>\n";
            $xml .= "\t\t<requiredversion>{$val}</requiredversion>\n";
            $xml .= "\t</requires>\n";
        }

        // Root directory entry (required by ExpandXMLPackage which only writes
        // files when the module directory already exists - the first entry triggers mkdir)
        $xml .= "\t<file>\n";
        $xml .= "\t\t<filename>/</filename>\n";
        $xml .= "\t\t<isdir>1</isdir>\n";
        $xml .= "\t</file>\n";

        foreach ($files as $file) {
            // Strip module dir prefix
            $relative = $file;
            if (strpos($file, $module_dir) === 0) {
                $relative = substr($file, strlen($module_dir));
            }
            if ($relative === '' || $relative === false) continue;

            $xml .= "\t<file>\n";
            $xml .= "\t\t<filename>{$relative}</filename>\n";

            $filespec = $module_dir . DIRECTORY_SEPARATOR . $relative;
            if (is_dir($filespec)) {
                $xml .= "\t\t<isdir>1</isdir>\n";
            } else {
                $xml .= "\t\t<isdir>0</isdir>\n";
                $data = base64_encode(file_get_contents($filespec));
                $xml .= "\t\t<data><![CDATA[" . $data . "]]></data>\n";
            }

            $xml .= "\t</file>\n";
        }

        $xml .= "</module>\n";
        return $xml;
    }

    private function buildExcludePatterns(string $module_dir, string $module_name): array
    {
        $distignore = $module_dir . DIRECTORY_SEPARATOR . '.distignore';
        $patterns = [];

        if (file_exists($distignore)) {
            $lines = file($distignore, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || $line[0] === '#') continue;
                $patterns[] = $line;
            }
        } else {
            // Default exclusions
            $patterns = [
                '.git', '.gitignore', '.kiro', '.claude', '.amazonq',
                '.distignore', '.env', '.tmp',
                'build', 'releases', 'moduleinfo.ini',
                'composer.json', 'composer.lock', 'README.md',
            ];
        }

        // Always exclude .git and related files
        $patterns[] = '.git';
        $patterns[] = '.gitignore';
        $patterns[] = '.gitattributes';
        $patterns[] = '.gitmodules';
        $patterns[] = '.gitkeep';
        // AI agent folders
        $patterns[] = '.kiro';
        $patterns[] = '.claude';
        $patterns[] = '.amazonq';
        $patterns[] = '.cursor';
        $patterns[] = '.copilot';
        // IDE folders
        $patterns[] = '.vscode';
        $patterns[] = '.vs';
        $patterns[] = '.idea';
        // Distribution meta
        $patterns[] = '.distignore';
        $patterns = array_unique($patterns);

        return $patterns;
    }

    private function getFileList(string $dir, array $exclude_patterns): array
    {
        $files = [];
        $this->scanDirectory($dir, $dir, $exclude_patterns, $files);
        sort($files);
        return $files;
    }

    private function scanDirectory(string $base_dir, string $current_dir, array $exclude_patterns, array &$files): void
    {
        $entries = scandir($current_dir);
        if ($entries === false) return;

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') continue;

            $full_path = $current_dir . DIRECTORY_SEPARATOR . $entry;
            $relative = substr($full_path, strlen($base_dir) + 1);

            // Check exclusions
            if ($this->isExcluded($entry, $relative, $exclude_patterns)) continue;

            if (is_dir($full_path)) {
                // Add directory entry
                $files[] = $full_path;
                // Recurse
                $this->scanDirectory($base_dir, $full_path, $exclude_patterns, $files);
            } else {
                $files[] = $full_path;
            }
        }
    }

    private function isExcluded(string $basename, string $relative_path, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            // Strip trailing slash (git convention for directories)
            $pattern = rtrim($pattern, '/');

            // Exact basename match
            if ($basename === $pattern) return true;

            // Path-based match (pattern contains /)
            if (strpos($pattern, '/') !== false) {
                if ($relative_path === $pattern || strpos($relative_path, $pattern . '/') === 0) {
                    return true;
                }
            }

            // Wildcard match
            if (strpos($pattern, '*') !== false) {
                if (fnmatch($pattern, $basename)) return true;
                if (fnmatch($pattern, $relative_path)) return true;
            }

            // .git in any nested path (submodules)
            if ($pattern === '.git' && (strpos($relative_path, '.git') !== false)) {
                if ($basename === '.git') return true;
            }
        }
        return false;
    }

    private function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
        if ($bytes >= 1024) return round($bytes / 1024, 1) . ' KB';
        return $bytes . ' bytes';
    }
}
