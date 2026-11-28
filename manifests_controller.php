<?php

/**
 * manifests class
 *
 * @package munkireport
 * @author 
 **/
class Manifests_controller extends Module_controller
{

    /*** Protect methods with auth! ****/
    function __construct()
    {
        // Store module path
        $this->module_path = dirname(__FILE__);
    }

    /**
     * Default method
     *
     * @author avb
     **/
    function index()
    {
        echo "You've loaded the Manifests module!";
    }



    /**
     * Get manifests statistics
     *
     *
     **/
    public function get_manifest_stats()
    {
        jsonView(
            Manifests_model::selectRaw('manifest_name, COUNT(manifest_name) AS count')
                ->filter()
                ->groupBy('manifest_name')
                ->orderBy('count', 'desc')
                ->get()
                ->toArray()
        );
    }

    /**
     * Get catalogs statistics
     *
     *
     **/
    public function get_catalog_stats()
    {
        jsonView(
            Manifests_model::selectRaw('catalogs, COUNT(catalogs) AS count')
                ->where('catalogs', '<>', '')
                ->filter()
                ->groupBy('catalogs')
                ->orderBy('count', 'desc')
                ->get()
                ->toArray()
        );
    }

    /**
     * Get self service manifest count widget
     *
     * @return void
     * @author joncrain
     *
     **/
    public function get_self_service()
    {
        jsonView(
            Manifests_model::selectRAW('DISTINCT machine.computer_name, manifests.serial_number, manifest_name')
                ->join('machine', 'machine.serial_number', '=', 'manifests.serial_number')
                //    ->join('reportdata', 'reportdata.serial_number', '=', 'manifests.serial_number')
                ->where('manifest_name', 'LIKE', '%SelfServe%')
                ->filter()
                ->get()
                ->toArray()
        );
    }

    /**
     * Get manifests information for serial_number
     *
     * @param string $serial serial number
     **/
    public function get_manifests_data($serial_number = '')
    {
        $manifests = Manifests_model::selectRaw('manifests.serial_number, manifest_name, catalogs, included_manifests, managed_installs, managed_uninstalls, optional_installs, managed_updates, featured_items, condition_check, conditional_items, display_name')
            ->where('manifests.serial_number', $serial_number)
            ->filter()
            ->get()
            ->toArray();

        jsonView([
            'manifests' => $manifests,
            'item_display_names' => $this->item_display_names_for_manifests($manifests),
        ]);
    }

    /**
     * Build pkg/manifest name → display_name map for items referenced by these manifests.
     *
     * @param array $manifests
     * @return array
     */
    private function item_display_names_for_manifests($manifests)
    {
        $map = [];
        $pkg_names = [];
        $list_keys = [
            'managed_installs',
            'managed_uninstalls',
            'optional_installs',
            'managed_updates',
            'featured_items',
        ];

        foreach ($manifests as $manifest) {
            foreach ($list_keys as $key) {
                if (empty($manifest[$key])) {
                    continue;
                }
                foreach (preg_split('/\s*,\s*/', $manifest[$key]) as $name) {
                    if ($name !== '') {
                        $pkg_names[$name] = true;
                    }
                }
            }

            if (! empty($manifest['conditional_items'])) {
                $this->collect_conditional_pkg_names($manifest['conditional_items'], $list_keys, $pkg_names);
            }
        }

        if (! empty($pkg_names) && class_exists('Managedinstalls_model')) {
            $rows = Managedinstalls_model::select('name', 'display_name')
                ->whereIn('name', array_keys($pkg_names))
                ->whereNotNull('display_name')
                ->where('display_name', '<>', '')
                ->groupBy('name', 'display_name')
                ->get();

            foreach ($rows as $row) {
                if (! isset($map[$row->name])) {
                    $map[$row->name] = $row->display_name;
                }
            }
        }

        // Manifest display names win for included_manifests labels
        foreach ($manifests as $manifest) {
            if (! empty($manifest['manifest_name']) && ! empty($manifest['display_name'])) {
                $map[$manifest['manifest_name']] = $manifest['display_name'];
            }
        }

        return $map;
    }

    /**
     * Collect package names from conditional_items JSON into $pkg_names.
     *
     * @param string $conditional_items_json
     * @param array $list_keys
     * @param array $pkg_names
     */
    private function collect_conditional_pkg_names($conditional_items_json, $list_keys, &$pkg_names)
    {
        $decoded = json_decode($conditional_items_json, true);
        if (! is_array($decoded)) {
            return;
        }

        $walk = function ($items) use (&$walk, $list_keys, &$pkg_names) {
            if (! is_array($items)) {
                return;
            }
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                foreach ($list_keys as $key) {
                    if (empty($item[$key])) {
                        continue;
                    }
                    if (is_array($item[$key])) {
                        foreach ($item[$key] as $name) {
                            if (is_string($name) && $name !== '') {
                                $pkg_names[$name] = true;
                            }
                        }
                    } else {
                        foreach (preg_split('/\s*,\s*/', (string) $item[$key]) as $name) {
                            if ($name !== '') {
                                $pkg_names[$name] = true;
                            }
                        }
                    }
                }
                if (! empty($item['conditional_items'])) {
                    $walk($item['conditional_items']);
                }
            }
        };

        $walk($decoded);
    }
} // END class Manifests_controller
