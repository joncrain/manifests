<div class="col-lg-4">
    <h4><i class="fa fa-book"></i> <span data-i18n="manifests.detail_widget.title"></span></h4>
    <div id="manifests-data"></div>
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

        mr.mwa2Link = "<?= conf('mwa2_link') ?>";
        $('#manifests-data')
            .append($('<table>')
                .attr('id','manifests-data-table')
                .addClass('table table-striped table-condensed')
                .append($('<tbody>')
                    .append($('<tr>')
                        .append($('<th>')
                            .text(i18n.t("manifests.detail_widget.manifest_item")))
                        .append($('<th>')
                            .text(i18n.t("manifests.detail_widget.catalog_item"))))));

        // Get Manifests data
        window.getManifestsDetailData().done(function(payload) {
            var data = payload.manifests || [];
            var table = $('#manifests-data-table');
            var rowsFragment = $(document.createDocumentFragment());

            $.each(data, function(index, item) {
                var $manifestCell = $('<td>');
                var manifestName = item.manifest_name || '';

                if (mr.mwa2Link !== "") {
                    if (manifestName !== "SelfServeManifest") {
                        $manifestCell.append(
                            $('<a>')
                                .attr('href', mr.mwa2Link + '/manifests/#' + encodeURIComponent(manifestName))
                                .text(manifestName)
                        );
                    } else {
                        $manifestCell.text(manifestName);
                    }
                } else {
                    $manifestCell.append($('<span>').text(manifestName));
                }

                rowsFragment.append(
                    $('<tr>')
                        .append($manifestCell)
                        .append($('<td>').text(item.catalogs || ''))
                );
            });

            table.append(rowsFragment);
        });
    });
</script>