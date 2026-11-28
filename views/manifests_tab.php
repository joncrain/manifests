<div id="manifests-tab"></div>

<style>
/* Some themes set .list-group-item padding with !important — override locally
   so package rows match table-condensed client-tab spacing a bit more. */
#manifests-tab .manifest-list > .list-group-item {
    padding: 4px 10px !important;
    line-height: 1.3;
    display: flex;
    align-items: center;
    gap: 6px;
}
#manifests-tab .manifest-list > .list-group-item .mr-app-icon-label {
    line-height: 1.3;
}
#manifests-tab .manifest-section > h4 {
    margin-top: 0;
    margin-bottom: 8px;
    line-height: 1.3;
}
#manifests-tab .manifest-section > div > table.table-condensed > tbody > tr > th,
#manifests-tab .manifest-section > div > table.table-condensed > tbody > tr > td {
    padding-top: 5px;
    padding-bottom: 5px;
    vertical-align: top;
    line-height: 1.3;
}
</style>

<div id="lister" style="font-size: large; float: right;">
    <a href="/show/listing/manifests/manifests" title="List">
        <i class="btn btn-default tab-btn fa fa-list-alt"></i>
    </a>
</div>
<div id="report_btn" style="font-size: large; float: right;">
    <a href="/show/report/manifests/manifests" title="Report">
        <i class="btn btn-default tab-btn fa fa-bar-chart-o"></i>
    </a>
</div>
<h2><i class="fa fa-layer-group"></i> <span data-i18n="manifests.client_tab"></span></h2>

<div id="unified-search-container" style="margin-bottom: 15px; max-width: 300px;">
    <input type="text" class="form-control input-sm" id="unified-manifest-search">
</div>

<script>
    $(document).on('appReady', function() {
        window.getManifestsDetailData = window.getManifestsDetailData || function() {
            if (window.mrManifestsDetailData) {
                return $.Deferred().resolve(window.mrManifestsDetailData).promise();
            }

            if (!window.mrManifestsDetailPromise) {
                window.mrManifestsDetailPromise = $.getJSON(appUrl + '/module/manifests/get_manifests_data/' + serialNumber)
                    .then(function(payload) {
                        // Support both new {manifests, item_display_names} and legacy array responses
                        if ($.isArray(payload)) {
                            window.mrManifestsDetailData = {
                                manifests: payload,
                                item_display_names: {}
                            };
                        } else {
                            window.mrManifestsDetailData = {
                                manifests: payload.manifests || [],
                                item_display_names: payload.item_display_names || {}
                            };
                        }
                        return window.mrManifestsDetailData;
                    })
                    .fail(function() {
                        window.mrManifestsDetailPromise = null;
                    });
            }

            return window.mrManifestsDetailPromise;
        };

        // Set placeholder for unified search
        $('#unified-manifest-search').attr('placeholder', i18n.t('manifests.search_all'));
        
        mr.mwa2Link = "<?= conf('mwa2_link') ?>";

        window.getManifestsDetailData().done(function(payload) {
            var data = payload.manifests || [];
            var itemDisplayNames = payload.item_display_names || {};

            // Set count of manifests items
            $('#manifests-cnt').text(data.length);

            // If there are no date, output message
            if (!data.length) {
                $('#manifests-tab')
                    .append($('<h4>')
                        .append(i18n.t('manifests.no_data')))
            } else {
                // Sort data hierarchically (SelfServeManifest first, then by dependency depth)
                var manifestIndex = {};
                var depthCache = {};

                data.forEach(function(manifest) {
                    manifestIndex[manifest.manifest_name] = manifest;
                });

                function getDependencyDepth(manifest, visited) {
                    if (!manifest || !manifest.manifest_name) {
                        return 0;
                    }

                    if (depthCache[manifest.manifest_name] !== undefined) {
                        return depthCache[manifest.manifest_name];
                    }

                    if (visited.has(manifest.manifest_name)) {
                        return 0; // Circular dependency, return 0 to break cycle
                    }
                    visited.add(manifest.manifest_name);
                    
                    if (!manifest.included_manifests || manifest.included_manifests.trim() === '') {
                        return 0; // Base manifest, no dependencies
                    }
                    
                    var included = manifest.included_manifests.split(',').map(function(m) {
                        return m.trim();
                    }).filter(function(m) {
                        return m.length > 0;
                    });
                    
                    if (included.length === 0) {
                        return 0;
                    }
                    
                    var maxDepth = 0;
                    for (var i = 0; i < included.length; i++) {
                        var includedManifest = manifestIndex[included[i]];
                        if (includedManifest) {
                            var depth = getDependencyDepth(includedManifest, new Set(visited));
                            maxDepth = Math.max(maxDepth, depth + 1);
                        }
                    }

                    depthCache[manifest.manifest_name] = maxDepth;
                    return maxDepth;
                }
                
                // Calculate depth for each manifest
                data.forEach(function(manifest) {
                    manifest._depth = getDependencyDepth(manifest, new Set());
                });
                
                // Sort: SelfServeManifest first, then by depth (shallowest first), then alphabetically
                data.sort(function(a, b) {
                    // SelfServeManifest always first
                    if (a.manifest_name === 'SelfServeManifest') return -1;
                    if (b.manifest_name === 'SelfServeManifest') return 1;
                    
                    // Then sort by depth (base manifests first)
                    if (a._depth !== b._depth) {
                        return a._depth - b._depth;
                    }
                    
                    // Same depth, sort alphabetically
                    return a.manifest_name.localeCompare(b.manifest_name);
                });

                var skipThese = ['id', 'name', 'serial_number'];
                // Properties that should be displayed as scrollable lists
                var listProperties = ['managed_installs', 'managed_uninstalls', 'optional_installs', 
                                     'managed_updates', 'featured_items', 'catalogs', 'included_manifests'];
                // Properties whose items are pkgs/apps (resolve display names)
                var displayNameProperties = ['managed_installs', 'managed_uninstalls', 'optional_installs',
                                            'managed_updates', 'featured_items', 'included_manifests'];
                // Pkg/app lists that can show local app icons (skip catalogs / included_manifests)
                var iconProperties = ['managed_installs', 'managed_uninstalls', 'optional_installs',
                                      'managed_updates', 'featured_items'];

                // Match listing / table-striped odd-row colour from the active theme
                var $stripeProbe = $('<table class="table table-striped"><tbody><tr><td></td></tr></tbody></table>')
                    .css({ position: 'absolute', left: '-9999px', visibility: 'hidden' })
                    .appendTo('body');
                var stripeColor = $stripeProbe.find('tr').css('background-color');
                $stripeProbe.remove();
                
                var manifestsFragment = $(document.createDocumentFragment());
                $.each(data, function(i, d) {
                    // First, collect conditional items organized by property type
                    var conditionalItemsByProp = {};
                    
                    // Recursive function to process conditional items (handles nested conditional_items)
                    function processConditionalItems(conditionalArray, parentCondition) {
                        if (!conditionalArray || !Array.isArray(conditionalArray)) {
                            return;
                        }
                        
                        for (var cond_i = 0; cond_i < conditionalArray.length; cond_i++) {
                            var cond_item = conditionalArray[cond_i];
                            var condition = cond_item['condition'] || '';
                            
                            // Build full condition path (combine parent + current condition)
                            var fullCondition = condition;
                            if (parentCondition && condition) {
                                fullCondition = parentCondition + ' AND ' + condition;
                            } else if (parentCondition) {
                                fullCondition = parentCondition;
                            }
                            
                            // Process each property in the conditional item
                            for (var cond_prop in cond_item) {
                                if (cond_prop === 'condition') {
                                    continue; // Skip the condition key itself
                                }
                                
                                // Handle nested conditional_items recursively
                                if (cond_prop === 'conditional_items') {
                                    processConditionalItems(cond_item[cond_prop], fullCondition);
                                    continue;
                                }
                                
                                if (cond_item[cond_prop] && cond_item[cond_prop] !== '' && cond_item[cond_prop] !== null) {
                                    // Initialize array if needed
                                    if (!conditionalItemsByProp[cond_prop]) {
                                        conditionalItemsByProp[cond_prop] = [];
                                    }
                                    
                                    // Handle both array and comma-separated string formats
                                    var cond_items = [];
                                    if (Array.isArray(cond_item[cond_prop])) {
                                        cond_items = cond_item[cond_prop];
                                    } else {
                                        cond_items = String(cond_item[cond_prop]).split(',').map(function(item) {
                                            return item.trim();
                                        }).filter(function(item) {
                                            return item.length > 0;
                                        });
                                    }
                                    
                                    // Add items with their full condition path
                                    $.each(cond_items, function(idx, item) {
                                        conditionalItemsByProp[cond_prop].push({
                                            item: item,
                                            condition: fullCondition
                                        });
                                    });
                                }
                            }
                        }
                    }
                    
                    if (d.conditional_items && d.conditional_items !== '' && d.conditional_items !== null) {
                        try {
                            var conditional_items_json = JSON.parse(d.conditional_items);
                            processConditionalItems(conditional_items_json, '');
                        } catch (e) {
                            console.error('Error parsing conditional_items:', e);
                        }
                    }
                    
                    // Generate rows for this manifest's component table
                    var rows = '';
                    var displayName = '';
                    for (var prop in d) {
                        // Skip skipThese
                        if (skipThese.indexOf(prop) == -1) {
                            if (d[prop] == '' || d[prop] == null || prop == 'manifest_name' || prop == 'conditional_items') {
                                // Do nothing for a blank entry or conditional_items (already processed)
                            } else if (prop == 'display_name') {
                                // Store display name to show at top
                                displayName = d[prop];
                            } else if (listProperties.indexOf(prop) !== -1) {
                                // Display as scrollable list with merged conditional items
                                var items = d[prop].split(',').map(function(item) {
                                    return item.trim();
                                }).filter(function(item) {
                                    return item.length > 0;
                                });
                                
                                // Add conditional items for this property
                                if (conditionalItemsByProp[prop]) {
                                    $.each(conditionalItemsByProp[prop], function(idx, condData) {
                                        items.push({
                                            name: condData.item,
                                            condition: condData.condition,
                                            isConditional: true
                                        });
                                    });
                                }
                                
                                // Convert regular items to objects for consistent handling
                                var useDisplayNames = displayNameProperties.indexOf(prop) !== -1;
                                var allItems = items.map(function(item) {
                                    var pkgName = typeof item === 'string' ? item : item.name;
                                    var resolved = useDisplayNames && itemDisplayNames[pkgName]
                                        ? itemDisplayNames[pkgName]
                                        : pkgName;
                                    if (typeof item === 'string') {
                                        return {
                                            name: pkgName,
                                            displayName: resolved,
                                            isConditional: false
                                        };
                                    }
                                    return {
                                        name: pkgName,
                                        displayName: resolved,
                                        condition: item.condition,
                                        isConditional: true
                                    };
                                });
                                
                                // Sort by displayed label
                                allItems.sort(function(a, b) {
                                    var nameA = a.displayName.toLowerCase();
                                    var nameB = b.displayName.toLowerCase();
                                    if (nameA < nameB) return -1;
                                    if (nameA > nameB) return 1;
                                    return 0;
                                });
                                
                                if (allItems.length > 0) {
                                    // Create unique ID for this list
                                    var listId = 'list-' + i + '-' + prop;
                                    
                                    var listHtml = '<div class="list-group scroll-box manifest-list" id="' + listId + '" style="max-height: 240px; overflow-y: auto; margin-bottom: 0;">';
                                    
                                    $.each(allItems, function(idx, itemData) {
                                        var pkgName = itemData.name;
                                        var label = itemData.displayName;
                                        var escapedPkg = $('<div>').text(pkgName).html();
                                        var escapedLabel = $('<div>').text(label).html();
                                        var escapedCondition = itemData.isConditional
                                            ? $('<div>').text(itemData.condition).html()
                                            : '';
                                        
                                        // Search matches pkg name, display name, and condition
                                        var searchableText = pkgName + ' ' + label;
                                        if (itemData.isConditional) {
                                            searchableText += ' ' + itemData.condition;
                                        }
                                        var escapedSearch = searchableText
                                            .replace(/"/g, '&quot;')
                                            .replace(/'/g, '&#39;');
                                        
                                        // Alt stripe only; spacing comes from #manifests-tab CSS above
                                        var borderStyle = idx === 0 ? 'border-top: none;' : '';
                                        var altBg = (idx % 2 === 0 && stripeColor)
                                            ? ' background-color: ' + stripeColor + ';'
                                            : '';
                                        var tipAttr = '';
                                        if (label !== pkgName) {
                                            tipAttr = ' data-toggle="tooltip" data-placement="top" title="' +
                                                escapedPkg.replace(/"/g, '&quot;') + '"';
                                        }
                                        var iconAttr = '';
                                        var labelHtml = escapedLabel;
                                        // Extra attrs/wrapper only when icons are on — stock markup otherwise
                                        if (iconProperties.indexOf(prop) !== -1
                                            && typeof mr.appIconsEnabled === 'function'
                                            && mr.appIconsEnabled()) {
                                            iconAttr = ' data-pkg-name="' + escapedPkg.replace(/"/g, '&quot;') +
                                                '" data-display-name="' + escapedLabel.replace(/"/g, '&quot;') + '"';
                                            labelHtml = '<span class="mr-app-label-text">' + escapedLabel + '</span>';
                                        }
                                        
                                        var itemHtml = '<span class="list-group-item" style="' +
                                            borderStyle + altBg + '" data-item-text="' + escapedSearch + '"' + tipAttr + iconAttr + '>' +
                                            labelHtml;
                                        
                                        // Add condition in brackets if conditional
                                        if (itemData.isConditional) {
                                            itemHtml += ' <span class="text-muted" style="font-style: italic;">[' +
                                                escapedCondition + ']</span>';
                                        }
                                        
                                        itemHtml += '</span>';
                                        listHtml += itemHtml;
                                    });
                                    listHtml += '</div>';
                                    
                                    // Use "User Installs" instead of "Managed Installs" for SelfServeManifest
                                    var labelKey = 'manifests.' + prop;
                                    if (d.manifest_name === 'SelfServeManifest' && prop === 'managed_installs') {
                                        labelKey = 'manifests.user_installs';
                                    }
                                    
                                    // Same th/td pattern as network / ms_office / etc. (table-condensed padding)
                                    rows += '<tr><th style="width: 22%; vertical-align: top;">' +
                                        i18n.t(labelKey) +
                                        '</th><td>' + listHtml + '</td></tr>';
                                }
                            } else {
                                rows += '<tr><th style="width: 22%; vertical-align: top;">' +
                                    i18n.t('manifests.' + prop) +
                                    '</th><td>' + d[prop] + '</td></tr>';
                            }
                        }
                    }

                    if (mr.mwa2Link !== "") {
                        if (d.manifest_name !== "SelfServeManifest") {
                            link = ' <a href="' + mr.mwa2Link + '/manifests/#' + d.manifest_name + '">' + d.manifest_name + '</a>'
                        } else {
                            link = ' ' + d.manifest_name
                        }
                    } else {
                        link = ' ' + d.manifest_name
                    }

                    var manifestHeader = $('<h4>')
                        .css('margin-bottom', '8px')
                        .append($('<i>')
                            .addClass('fa fa-book'))
                        .append(link);
                    
                    // Add display name if it exists
                    if (displayName && displayName !== '') {
                        manifestHeader.append(' ')
                            .append($('<small class="text-muted">')
                                .text('(' + displayName + ')'));
                    }

                    // Same pattern as other tabs: h4 + striped table of this item's fields
                    var manifestContainer = $('<div class="manifest-section">')
                        .css('margin-bottom', '28px');
                    manifestContainer.append(manifestHeader);
                    if (rows) {
                        manifestContainer.append($('<div style="max-width:800px;">')
                            .append($('<table>')
                                .addClass('table table-striped table-condensed')
                                .append($('<tbody>')
                                    .append(rows))));
                    }
                    
                    // Clearer break after SelfServeManifest
                    if (d.manifest_name === 'SelfServeManifest') {
                        manifestContainer.css('margin-bottom', '8px');
                        manifestContainer.append($('<div>')
                            .css('max-width', '800px')
                            .css('margin', '18px 0 22px')
                            .css('border-bottom', '1px solid rgba(127,127,127,0.35)'));
                    }
                    
                    manifestsFragment.append(manifestContainer);
                });
                $('#manifests-tab').append(manifestsFragment);

                // Local app icons (custom.js) — attach after HTML parse so error handlers stick
                if (typeof mr.appIcon === 'function' && mr.appIconsEnabled()) {
                    $('#manifests-tab .manifest-list .list-group-item[data-pkg-name]').each(function() {
                        var $item = $(this),
                            $label = $item.children('.mr-app-label-text').first();
                        if ($label.length) {
                            $label.replaceWith(mr.appIcon(
                                $item.attr('data-pkg-name'),
                                $item.attr('data-display-name')
                            ));
                        }
                    });
                }

                $('#manifests-tab').find('[data-toggle="tooltip"]').tooltip({
                    placement: 'top',
                    container: 'body'
                });
            }
        });
        
        // Unified search functionality - filters all lists
        $('#unified-manifest-search').on('keyup', function() {
            var searchText = $(this).val().toLowerCase();
            
            $('.manifest-list .list-group-item').each(function() {
                var itemText = String($(this).data('item-text') || '').toLowerCase();
                if (searchText === '' || itemText.indexOf(searchText) !== -1) {
                    $(this).show();
                } else {
                    $(this).hide();
                }
            });
        });
    });
</script>
