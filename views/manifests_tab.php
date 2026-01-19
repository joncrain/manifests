<div id="manifests-tab"></div>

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
<h2><i class="fa fa-list-alt"></i> <span data-i18n="manifests.client_tab"></span></h2>

<div id="unified-search-container" style="margin-bottom: 15px; max-width: 300px;">
    <input type="text" class="form-control input-sm" id="unified-manifest-search">
</div>

<script>
    $(document).on('appReady', function() {
        // Set placeholder for unified search
        $('#unified-manifest-search').attr('placeholder', i18n.t('manifests.search_all'));
        
        mr.mwa2Link = "<?= conf('mwa2_link') ?>";

        $.getJSON(appUrl + '/module/manifests/get_manifests_data/' + serialNumber, function(data) {
            // Set count of manifests items
            $('#manifests-cnt').text(data.length);

            // If there are no date, output message
            if (!data.length) {
                $('#manifests-tab')
                    .append($('<h4>')
                        .append(i18n.t('manifests.no_data')))
            } else {
                // Sort data hierarchically (SelfServeManifest first, then by dependency depth)
                function getDependencyDepth(manifest, allManifests, visited) {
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
                        var includedManifest = allManifests.find(function(m) {
                            return m.manifest_name === included[i];
                        });
                        if (includedManifest) {
                            var depth = getDependencyDepth(includedManifest, allManifests, new Set(visited));
                            maxDepth = Math.max(maxDepth, depth + 1);
                        }
                    }
                    return maxDepth;
                }
                
                // Calculate depth for each manifest
                data.forEach(function(manifest) {
                    manifest._depth = getDependencyDepth(manifest, data, new Set());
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
                    
                    // Generate rows from data
                    var rows = ''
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
                                var allItems = items.map(function(item) {
                                    if (typeof item === 'string') {
                                        return { name: item, isConditional: false };
                                    }
                                    return item;
                                });
                                
                                // Sort all items alphabetically by name
                                allItems.sort(function(a, b) {
                                    var nameA = a.name.toLowerCase();
                                    var nameB = b.name.toLowerCase();
                                    if (nameA < nameB) return -1;
                                    if (nameA > nameB) return 1;
                                    return 0;
                                });
                                
                                if (allItems.length > 0) {
                                    // Create unique ID for this list
                                    var listId = 'list-' + i + '-' + prop;
                                    
                                    var listHtml = '<div class="list-group scroll-box manifest-list" id="' + listId + '" style="max-height: 195px; overflow-y: auto; margin-bottom: 0;">';
                                    
                                    $.each(allItems, function(idx, itemData) {
                                        var itemName = itemData.name;
                                        var escapedItem = itemName.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
                                        var escapedCondition = itemData.isConditional ? itemData.condition.replace(/"/g, '&quot;').replace(/'/g, '&#39;') : '';
                                        
                                        // Build searchable text (item name + condition)
                                        var searchableText = itemName;
                                        if (itemData.isConditional) {
                                            searchableText += ' ' + itemData.condition;
                                        }
                                        
                                        // Style with thinner borders and tighter spacing
                                        var borderStyle = idx === 0 ? 'border-top: none;' : 'border-top: 0.5px solid rgba(0,0,0,0.1);';
                                        var itemHtml = '<span class="list-group-item" style="padding: 0.5px 8px; font-size: 11px; line-height: 1.0; border-width: 0.5px; ' + borderStyle + '" data-item-text="' + 
                                            escapedItem + (escapedCondition ? ' ' + escapedCondition : '') + '">';
                                        
                                        itemHtml += itemName;
                                        
                                        // Add condition in brackets if conditional
                                        if (itemData.isConditional) {
                                            itemHtml += ' <span class="text-muted" style="font-style: italic;">[' + 
                                                $('<div>').text(itemData.condition).html() + ']</span>';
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
                                    
                                    rows = rows + '<tr><th style="width: 20%;">' + i18n.t(labelKey) + '</th><td style="padding: 3px;">' + listHtml + '</td></tr>';
                                }
                            } else {
                                rows = rows + '<tr><th style="width: 20%;">' + i18n.t('manifests.' + prop) + '</th><td>' + d[prop] + '</td></tr>';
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
                        .append($('<i>')
                            .addClass('fa fa-book'))
                        .append(link);
                    
                    // Add display name if it exists
                    if (displayName && displayName !== '') {
                        manifestHeader.append($('<span>')
                            .css('margin-left', '10px')
                            .css('font-weight', 'normal')
                            .css('color', '#666')
                            .css('font-size', '0.9em')
                            .text('(' + displayName + ')'));
                    }

                    var manifestContainer = $('<div>');
                    manifestContainer.append(manifestHeader);
                    manifestContainer.append($('<div style="max-width:800px;">')
                        //                        .addClass('table-responsive')
                        .append($('<table>')
                            .addClass('table table-striped table-condensed')
                            .append($('<tbody>')
                                .append(rows))));
                    
                    // Add separator line under SelfServeManifest
                    if (d.manifest_name === 'SelfServeManifest') {
                        manifestContainer.append($('<div>')
                            .css('max-width', '800px')
                            .css('margin-top', '15px')
                            .css('margin-bottom', '15px')
                            .css('border-bottom', '1px solid rgba(0,0,0,0.15)'));
                    }
                    
                    $('#manifests-tab').append(manifestContainer);
                })
            }
        });
        
        // Unified search functionality - filters all lists
        $('#unified-manifest-search').on('keyup', function() {
            var searchText = $(this).val().toLowerCase();
            
            $('.manifest-list .list-group-item').each(function() {
                var itemText = $(this).data('item-text').toLowerCase();
                if (searchText === '' || itemText.indexOf(searchText) !== -1) {
                    $(this).show();
                } else {
                    $(this).hide();
                }
            });
        });
    });
</script>
