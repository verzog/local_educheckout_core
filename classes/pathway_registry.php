<?php
// This file is part of EduCheckout Platform — https://educheckout.com
//
// EduCheckout Platform is proprietary software. Unauthorised copying,
// modification, distribution, or use of this software, via any medium,
// is strictly prohibited unless explicitly authorised in writing by
// Vernon Spain.
//
// @package    local_educheckout_core
// @copyright  2025 Vernon Spain (https://educheckout.com)
// @author     Vernon Spain <hello@educheckout.com>
// @license    Proprietary — see LICENSE.txt in the plugin root for full terms

namespace local_educheckout_core;

defined('MOODLE_INTERNAL') || die();

/**
 * EduCheckout Platform pathway registry.
 *
 * Maintains the canonical list of known pathways and provides methods
 * for discovering which ones are installed and licensed on this site.
 *
 * This class is intentionally static — it holds no instance state.
 * The registry is a read-only view of the current plugin landscape;
 * all persistent data lives in config_plugins (written by the task).
 *
 * Discovery convention:
 *   Each pathway plugin must provide a class at:
 *     local/educheckout_{name}/classes/pathway_provider.php
 *   with namespace local_educheckout_{name} and class pathway_provider,
 *   extending \local_educheckout_core\base_provider.
 *
 * Usage examples:
 *   // Get all installed and licensed pathways (for dashboard, task):
 *   $pathways = pathway_registry::get_active_pathways();
 *
 *   // Check if a specific pathway is usable:
 *   if (pathway_registry::is_active('vet')) { ... }
 *
 *   // Get the provider class for a pathway:
 *   $provider = pathway_registry::get_provider('vet');
 *   $count = $provider::count_active_enrolments();
 *
 * @package    local_educheckout_core
 * @copyright  2025 Vernon Spain (https://educheckout.com)
 * @license    Proprietary — see LICENSE.txt in the plugin root for full terms
 */
class pathway_registry
{

    /**
     * Canonical map of pathway machine names to their provider class names.
     *
     * This list is the single source of truth for which pathways exist.
     * Adding a new pathway to the platform means adding it here.
     *
     * Key   = machine name (matches the 'pathway' DB column)
     * Value = fully-qualified provider class name
     *
     * @var array<string, string>
     */
    private static array $known_pathways = [
        'vet'          => \local_educheckout_vet\pathway_provider::class,
        'he'           => \local_educheckout_he\pathway_provider::class,
        'membership'   => \local_educheckout_membership\pathway_provider::class,
        'shortcourses' => \local_educheckout_shortcourses\pathway_provider::class,
    ];

    /**
     * Runtime cache — populated on first call, cleared by reset_cache().
     * Keyed by pathway name; value is the provider class name string.
     *
     * @var array<string, string>|null  Null = not yet populated.
     */
    private static ?array $installed_cache = null;

    /**
     * @var array<string, string>|null Active pathway cache.
     */
    private static ?array $active_cache = null;

    // -----------------------------------------------------------------------
    // Primary API
    // -----------------------------------------------------------------------

    /**
     * Returns all pathways that are installed AND licensed on this site.
     *
     * "Active" = plugin is on disk (is_installed() = true) AND has a valid
     * licence token (is_licensed() = true).
     *
     * This is the method called by the dashboard block and the nightly task.
     * Results are cached for the lifetime of the request.
     *
     * @return array<string, string> Map of name → provider class name.
     *                               Empty array if no pathways are active.
     */
    public static function get_active_pathways() : array
    {
        if (self::$active_cache !== null) {
            return self::$active_cache;
        }

        self::$active_cache = [];

        foreach (self::get_installed_pathways() as $name => $class) {
            if (self::class_is_valid($class) && $class::is_licensed()) {
                self::$active_cache[$name] = $class;
            }
        }

        return self::$active_cache;
    }

    /**
     * Returns all pathways that are installed on this site (licensed or not).
     *
     * Useful for the admin registry page, which should show unlicensed
     * pathways with an "upgrade" prompt rather than hiding them entirely.
     *
     * Results are cached for the lifetime of the request.
     *
     * @return array<string, string> Map of name → provider class name.
     */
    public static function get_installed_pathways() : array
    {
        if (self::$installed_cache !== null) {
            return self::$installed_cache;
        }

        self::$installed_cache = [];

        foreach (self::$known_pathways as $name => $class) {
            // class_exists() with autoload triggers Moodle's class loader.
            // If the pathway plugin is not installed, the class won't exist.
            if (class_exists($class, true)) {
                if (self::class_is_valid($class) && $class::is_installed()) {
                    self::$installed_cache[$name] = $class;
                }
            }
        }

        return self::$installed_cache;
    }

    /**
     * Returns all known pathway names, regardless of install or licence state.
     *
     * Useful for admin pages that need to show the full pathway catalogue
     * with install/licence status for each entry.
     *
     * @return array<string, string> Map of name → provider class name.
     */
    public static function get_all_known_pathways() : array
    {
        return self::$known_pathways;
    }

    /**
     * Returns the provider class name for a single pathway.
     *
     * Does not check installed or licensed state — callers must do that
     * themselves if required.
     *
     * @param  string      $name Machine name (e.g. 'vet').
     * @return string|null       Fully-qualified class name, or null if unknown.
     */
    public static function get_provider(string $name) : ?string
    {
        return self::$known_pathways[$name] ?? null;
    }

    // -----------------------------------------------------------------------
    // State checks
    // -----------------------------------------------------------------------

    /**
     * Returns true if the named pathway is installed AND licensed.
     *
     * @param  string $name Machine name (e.g. 'vet').
     * @return bool
     */
    public static function is_active(string $name) : bool
    {
        return array_key_exists($name, self::get_active_pathways());
    }

    /**
     * Returns true if the named pathway is installed (regardless of licence).
     *
     * @param  string $name Machine name (e.g. 'vet').
     * @return bool
     */
    public static function is_installed(string $name) : bool
    {
        return array_key_exists($name, self::get_installed_pathways());
    }

    /**
     * Returns true if the pathway name is in the known pathways list.
     *
     * Does not check install or licence state.
     *
     * @param  string $name Machine name.
     * @return bool
     */
    public static function is_known(string $name) : bool
    {
        return array_key_exists($name, self::$known_pathways);
    }

    // -----------------------------------------------------------------------
    // Enrolment aggregation (used by the nightly task)
    // -----------------------------------------------------------------------

    /**
     * Returns the total active enrolment count across all active pathways.
     *
     * Calls count_active_enrolments() on each active pathway and sums
     * the results. Errors from individual pathways are logged and skipped
     * rather than aborting the count.
     *
     * @return int Total active enrolments site-wide.
     */
    public static function get_total_active_enrolments() : int
    {
        $total = 0;

        foreach (self::get_active_pathways() as $name => $class) {
            try {
                $total += $class::count_active_enrolments();
            }
            catch (\Throwable $e) {
                debugging(sprintf(
                    'pathway_registry: could not count enrolments for pathway "%s": %s',
                    $name,
                    $e->getMessage()
                ), DEBUG_DEVELOPER);
            }
        }

        return $total;
    }

    // -----------------------------------------------------------------------
    // Status data (for admin pages and dashboard)
    // -----------------------------------------------------------------------

    /**
     * Returns a status summary for every known pathway.
     *
     * Used by the admin pathway registry page to display a table of all
     * pathways with their install and licence status.
     *
     * Each entry in the returned array:
     * [
     *   'name'        => string,  // machine name
     *   'label'       => string,  // human-readable label (if installed)
     *   'description' => string,  // description (if installed)
     *   'component'   => string,  // frankenstyle component name
     *   'installed'   => bool,
     *   'licensed'    => bool,
     *   'active'      => bool,    // installed && licensed
     * ]
     *
     * @return array<int, array> List of pathway status entries.
     */
    public static function get_registry_status() : array
    {
        $status = [];

        foreach (self::$known_pathways as $name => $class) {
            $installed = false;
            $licensed  = false;
            $label     = $name;
            $desc      = '';
            $component = '';

            if (class_exists($class, true) && self::class_is_valid($class)) {
                $installed = $class::is_installed();
                $licensed  = $installed && $class::is_licensed();
                $label     = $class::get_label();
                $desc      = $class::get_description();
                $component = $class::get_component();
            }

            $status[] = [
                'name'        => $name,
                'label'       => $label,
                'description' => $desc,
                'component'   => $component,
                'installed'   => $installed,
                'licensed'    => $licensed,
                'active'      => ($installed && $licensed),
            ];
        }

        return $status;
    }

    // -----------------------------------------------------------------------
    // Cache management
    // -----------------------------------------------------------------------

    /**
     * Clears the runtime caches.
     *
     * Call this in unit tests between test cases, or if a pathway's install
     * or licence state changes during the same request (rare but possible
     * during plugin installation).
     *
     * @return void
     */
    public static function reset_cache() : void
    {
        self::$installed_cache = null;
        self::$active_cache    = null;
    }

    // -----------------------------------------------------------------------
    // Private helpers
    // -----------------------------------------------------------------------

    /**
     * Validates that a class exists and extends base_provider.
     *
     * Guards against a pathway plugin that ships a class with the right
     * name but forgot to extend base_provider (or extends the wrong thing).
     *
     * @param  string $class Fully-qualified class name.
     * @return bool          True if the class is a valid pathway provider.
     */
    private static function class_is_valid(string $class) : bool
    {
        if (!class_exists($class, true)) {
            return false;
        }

        return is_subclass_of($class, base_provider::class);
    }
}
