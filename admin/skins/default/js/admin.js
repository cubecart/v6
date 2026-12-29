// Source: https://stackoverflow.com/questions/30106476/using-javascripts-atob-to-decode-base64-doesnt-properly-decode-utf-8-strings
function b64EncodeUnicode(str) {
    return btoa(encodeURIComponent(str).replace(/%([0-9A-F]{2})/g,
        function toSolidBytes(match, p1) {
            return String.fromCharCode('0x' + p1);
    }));
}
function b64DecodeUnicode(str) {
    return decodeURIComponent(atob(str).split('').map(function(c) {
        return '%' + ('00' + c.charCodeAt(0).toString(16)).slice(-2);
    }).join(''));
}

$(document).ready(function() {
    window.ADMIN_FILE = $("#val_admin_file").text() || "admin.php";
    window.ADMIN_FOLDER = $("#val_admin_folder").text() || "admin";
    window.SKIN_FOLDER  = $("#val_skin_folder").text()  || "default";
    window.IMG_PATH = `${ADMIN_FOLDER}/skins/${SKIN_FOLDER}/images/`;
    window.LANG = {
    disable:  $("#val_lang_disable").text()  || "Disable",
    enable:   $("#val_lang_enable").text()   || "Enable",
    disabled: $("#val_lang_disabled").text() || "Disabled",
    enabled:  $("#val_lang_enabled").text()  || "Enabled"
    };
    $(function() {
        let counter = $('#spec-container .spec-row').length-1;
        let lang_value = $('#lang_name').text() || 'Value';
        let lang_name = $('#lang_name').text() || 'Name';
        function rebuildSpecArray() {
            const specs = [];
            $('#spec-container .spec-row').each(function () {
                const name  = $(this).find('input[name*="[name]"]').val().trim();
                const value = $(this).find('input[name*="[value]"]').val().trim();
                if (name !== '' && value !== '') {
                    specs.push([name, value]);
                }
            });
            // UTF-8 before base64: btoa() only takes Latin-1, so a spec such as
            // "10 × 20 cm" was mangled and one with "–" threw (#4303).
            const bytes = new TextEncoder().encode(JSON.stringify(specs));
            let binary = '';
            bytes.forEach(function (b) { binary += String.fromCharCode(b); });
            $('#spec_array').val(btoa(binary));
        }

        $('#spec-container').on('click', '.add', function(e) {
            e.preventDefault();
            counter++;
            $(this).removeClass('add').addClass('remove').attr('title', 'Remove').html('<i class="fa fa-times"></i>');
            const newRow = `
            <div class="spec-row">
                <input type="text" name="specs[${counter}][name]" class="textbox spec-row__name" placeholder="${lang_name}">
                <input type="text" name="specs[${counter}][value]" class="textbox spec-row__value" placeholder="${lang_value}">
                <button type="button" class="add spec-row__btn" title="Add"><i class="fa fa-plus"></i></button>
            </div>`;
            $('#spec-container').append(newRow);
            rebuildSpecArray();
        });

        $('#spec-container').on('click', '.remove', function(e) {
            e.preventDefault();
            $(this).closest('.spec-row').remove();
            rebuildSpecArray();
        });

        $(document).on('focusout', '#spec-container .spec-row input', rebuildSpecArray);

        // Belt-and-braces: also rebuild right before any form submit so the
        // hidden field can never lag behind the visible rows.
        $(document).on('submit', 'form', rebuildSpecArray);
    });
    $('.copy_text').on("click", function() {
        var $el = $(this);
        navigator.clipboard.writeText($el.attr('data-value'));
        $el.addClass('copied');
        $el.find('.copy_feedback').remove();
        $el.append('<span class="copy_feedback">' + $el.attr('data-copied') + '</span>');
        clearTimeout($el.data('copyTimer'));
        $el.data('copyTimer', setTimeout(function() {
            $el.removeClass('copied');
            $el.find('.copy_feedback').remove();
        }, 1500));
    });

    const debounce = (fn, ms = 120) => {
    let t;
    return function (...args) {
        clearTimeout(t);
        t = setTimeout(() => fn.apply(this, args), ms);
    };
    };

    $(document).on("keyup", ".strlen", debounce(function () {
    const rel = this.getAttribute("rel");
    if (rel) {
        const target = document.getElementById(rel);
        if (target) target.innerText = this.value.length || '';
    }
    }, 150));
    
    $(".editable_phrase").on("focusout", function() {
        var phrase_id = $(this).attr('rel');
        if($(this).val() == $('#default_' + phrase_id).val() && !$(this).hasClass('reverted')) {
            $('#string_' + phrase_id).prop("disabled", true);
        }
    });

    $('.done_toggle').on("click",function() {
        var this_toggle = $(this);
        var requestData = {};
        requestData['status'] = $(this).attr('data-status');  
        requestData['id'] = $(this).attr('data-id');
        requestData['table'] = $(this).attr('data-table');
        requestData['token'] = $('.cc_session_token').val();
        $.ajax({
            type: 'post',
            url: "?_g=xml&function=doneToggle",
            data: requestData,
            dataType: "text",
            success: function(responseData) {
               const r = JSON.parse(responseData);
               if(r['success']=='1') {
                    if(requestData['status'] == 1) {
                        this_toggle.removeClass('fa-check-circle');
                        this_toggle.addClass('fa-times-circle');
                        this_toggle.attr('data-status',0);
                        if($('#warn_'+r['id']).length) {
                            $('#warn_'+r['id']).remove();
                        }
                    } else if(r['status']=='0') {
                        this_toggle.removeClass('fa-times-circle');
                        this_toggle.addClass('fa-check-circle');
                        this_toggle.attr('data-status',1);
                    } else if(r['status']=='warn') {
                        this_toggle.remove();
                    }
               }
            }
         });
    });

    setTimeout(function() {
        window.scrollTo(-81, 0);
        if($(".fm-item.hilighted").length) {
            $('html, body').animate({
                scrollTop: $('.fm-item.hilighted').offset().top
            }, 'slow');
        }
    }, 1);

    var lang = {
        disable:  $("#val_lang_disable").length  ? LANG.disable  : 'Disable',
        enable:   $("#val_lang_enable").length   ? LANG.enable   : 'Enable',
        disabled: $("#val_lang_disabled").length ? LANG.disabled : 'Disabled',
        enabled:  $("#val_lang_enabled").length  ? LANG.enabled  : 'Enabled'
    }

    var config = {
        skin_folder:    $("#val_skin_folder").length ? SKIN_FOLDER : 'default',
        admin_folder:   $("#val_admin_folder").length ? ADMIN_FOLDER : 'admin',
        admin_file:     $("#val_admin_file").length ? ADMIN_FILE : 'admin.php' 
    }
    if($("input#product_code").length > 0) {
        $("input#product_code").val().length > 0 ? $("input#product_code_auto").val('0') : $("input#product_code_auto").val('1'); $("input#product_code_auto").trigger("change");
    }

    ccInitToggles(document);
    ccWatchToggles();

    $('#submit_multi').on("click",function() {
        if($('select[name="multi-action"]').val() == 'delete') {
            if(!confirm($(this).attr("data-confirm"))) {
                return false;
            }          
        }
    });

    $("#content_body").on("click", "#rebuild_elastic", function() {
        $(this).hide();
        $('#progress_wrapper').css("display", "block");
        $("#es_count").html('-');
        $("#es_size").html('-');
        ajaxElasticSearch(1);
    });

    $('.chzn-select').chosen({width:"500px",search_contains:true});
    var t = !1;
    if (jQuery.debug = function(t) {
            window.console ? console.debug("CubeCart: " + t) : alert(t)
        }, jQuery.fn.insertAtCaret = function(t) {
            return this.each(function() {
                if (document.selection) this.focus(), sel = document.selection.createRange(), sel.text = t, this.focus();
                else if (this.selectionStart || "0" == this.selectionStart) {
                    var e = this.selectionStart,
                        i = this.selectionEnd,
                        a = this.scrollTop;
                    this.value = this.value.substring(0, e) + t + this.value.substring(i, this.value.length), this.focus(), this.selectionStart = e + t.length, this.selectionEnd = e + t.length, this.scrollTop = a
                } else this.value += t, this.focus()
            })
        }, jQuery.fn.confirmPassword = function(t) {
            var e = jQuery.extend({
                updateOn: "keyup"
            }, t);
            this.on(e.updateOn, function() {
                if (jQuery(this).removeClass("ps-match ps-nomatch error"), "" != jQuery(this).val()) {
                    var t = jQuery(this).attr("rel");
                    jQuery(this).addClass(jQuery("#" + t).val() === jQuery(this).val() && "" != jQuery(this).val() ? "ps-match" : "ps-nomatch error")
                }
            })
        }, jQuery.fn.exists = function() {
            return 0 != jQuery(this).length
        }, top.location.href != self.location.href && (top.location = self.location.href), $("input:text,input:password,textarea").each(function() {
            var t = $(this).attr("title");
            "undefined" != typeof t && t.length >= 1 && ("" == $(this).val() && $(this).val(t), $(this).on("focus", function() {
                $(this).val() == t && $(this).val("")
            }).on("blur", function() {
                "" == $(this).val() && $(this).val(t)
            }).parents("form:first").on("submit", function() {
                $("input:text,input:password,textarea", this).each(function() {
                    $(this).val() == t && $(this).val("")
                })
            }))
        }), $("input:submit.update").on("click", function() {
            $("select.required").removeClass("required")
        }), $("select.update_form").on("change", function() {
            $("input.required").removeClass("required"), $(this).parents("form").trigger("submit")
        }), $("form").on("submit", function() {
            var e = !0;
            if (t = !1, $("#inventory-list").exists() && !$("input[name*=inv]").exists()) return $(".inline-add:first").addClass("highlight"), !1;
            $(".required-error").removeClass("required-error"), $(":checkbox.ignore").each(function () { if (!this.checked) $(this).prop("disabled", true); });
            var i = $($("div.tab_content").exists() ? "div.tab_content:visible" : this);
            if ($(i).find(".required:input:not(:hidden)").each(function() {
                    var t = $(this).val();
                    if ($(this).attr("original"), "" == t.replace(/\s/i, "")) {
                        var i = $(this).attr("id");
                        $(this).addClass("required-error").on("change", function() {
                            $(this).val() != $(this).attr("original") && ($(this).removeClass("required-error"), $("#error_" + i + ".error").hide("fast"))
                        }), $("#error_" + i + ".error").show("fast"), e = !1
                    }
                }), $(".inline-add:input").each(function() {
                    $(this).hasClass("not-empty"), $(this).val() != $(this).attr("original") && ($(this).parents(".inline-add:first").addClass("highlight"), e = !1)
                }), $(i).find("select.required:not(:hidden)").each(function() {
                    if (0 == $(this).val()) {
                        var t = $(this).attr("id");
                        $(this).addClass("required-error").on("change", function() {
                            $(this).val() != $(this).attr("original") && ($(this).removeClass("required-error"), $("#error_" + t + ".error").hide("fast"))
                        }), $("#error_" + t + ".error").show("fast"), e = !1
                    }
                }), e) return window.onbeforeunload = null, !0;
            var a = $(".required-error:first"),
                n = a.position();
            return $("html, body").animate({
                scrollTop: n.top - 50
            }, "slow"), t = !0, !1
        }), $(".check-all").on("click", function(ev){
        if ($(this).is("a")) ev.preventDefault();
        const group  = $(this).attr("rel");
        const $boxes = $("input[type=checkbox]." + group);
        const state  = this.type === "checkbox" ? this.checked : !$boxes.prop("checked");
        $boxes.prop("checked", !!state).trigger("change");
        }), $("select.auto_submit").each(function() {
            $(this).hasClass("show_submit") || $(this).parents("form:first").find("input:submit").hide()
        }).on("change", function() {
            $(this).parents("form:first").trigger("submit")
        }), $(".insert-text").on("click", function() {
            var t = "#" + $(this).attr("target"),
                e = $(this).text();
            return $(t).insertAtCaret(e), !1
        }), $("img.autosubmit").each(function() {
            if ($(this).hasClass("form-name")) {
                var t = $(this).attr("rel");
                $("form#" + t).trigger("submit")
            } else $(this).parents("form").trigger("submit")
        }), $("#navigation div.menu").on("click", function() {
            var t = $(this).attr("id");
            $("#menu_" + t).toggle("fast", function() {
                var e = $(this).is(":visible");
                $.cookie("cc_nav_" + t, e), e ? $("#" + t + " i").addClass("fa-minus-square-o").removeClass("fa-plus-square-o") : $("#" + t + " i").removeClass("fa-minus-square-o").addClass("fa-plus-square-o")
            })
        }), $(".duplicate").on("click", function() {
            $(this).attr("rel")
        }), "undefined" != typeof gui_message_json && "object" == typeof gui_message_json)
        for (var e in gui_message_json) $("#" + e).addClass("required-error").val("");

        $("#bulk_price_method").on("change", function() {
            if($(this).val()=='percent') {
                $("#bulk_price_action").hide();
                $("#bulk_price_percent_symbol").show();
            } else {
                $("#bulk_price_action").show();
                $("#bulk_price_percent_symbol").hide();
            }
        });

        if ($("#bulk_price_save").length) {

            var steps = [
                { el: '#bulk_price_target', th: '#th_target', valid: function() { return $(this.el).val() !== null; } },
                { el: '#bulk_price_method', th: '#th_method', valid: function() { return $(this.el).val() !== null; } },
                { el: '#bulk_price_action', th: '#th_action', valid: function() { return $(this.el).val() !== null || $(this.el).is(':hidden'); } },
                { el: '#bulk_price_value',  th: '#th_value',  valid: function() { var v = String($(this.el).val() || '').trim(); return v !== '' && !isNaN(v - parseFloat(v)); } },
                { el: '#bulk_price_field',  th: '#th_field',  valid: function() { return ($(this.el).val() || []).length > 0; } }
            ];

            function bulkPriceActivateStep(index) {
                if (index >= steps.length) return;
                var s = steps[index];
                $(s.el).prop('disabled', false);
                $(s.th).removeClass('bulk-price-inactive');
            }

            function bulkPriceDeactivateFrom(index) {
                for (var i = index; i < steps.length; i++) {
                    var s = steps[i];
                    $(s.el).prop('disabled', true).css('border-color', '');
                    $(s.th).addClass('bulk-price-inactive');
                }
            }

            function bulkPriceValidate() {
                var allValid = true;
                for (var i = 0; i < steps.length; i++) {
                    var s = steps[i];
                    if ($(s.el).prop('disabled')) {
                        allValid = false;
                        break;
                    }
                    var ok = s.valid();
                    $(s.el).css('border-color', ok ? '#5cb85c' : '#d9534f');
                    if (ok) {
                        bulkPriceActivateStep(i + 1);
                    } else {
                        bulkPriceDeactivateFrom(i + 1);
                        allValid = false;
                        break;
                    }
                }
                var stepsComplete = allValid;
                var itemsValid = $("#bulk_price_target").val() === 'categories' ? $("input[name='category[]']:checked").length > 0 : $("#selected_products input[name='product[]']").length > 0;
                if (!itemsValid) allValid = false;
                $("#bulk_price_save").prop('disabled', !allValid);

                var $products = $("#bulk_update_products");
                if (stepsComplete && !itemsValid) {
                    if (!$products.hasClass('bulk-price-attention')) {
                        $products.addClass('bulk-price-attention');
                        $('html, body').animate({ scrollTop: $products.offset().top - 20 }, 300);
                    }
                } else {
                    $products.removeClass('bulk-price-attention');
                }
            }

            $("#bulk_price_field").on('mousedown', function(e) {
                var option = $(e.target);
                if (option.is('option') && option.val() == 'all') {
                    e.preventDefault();
                    var allSelected = option.prop('selected');
                    $(this).find('option').prop('selected', !allSelected);
                    bulkPriceValidate();
                }
            });

            $("#bulk_price_target, #bulk_price_method, #bulk_price_action, #bulk_price_field").on('change', bulkPriceValidate);
            $("#bulk_price_value").on('input', bulkPriceValidate);
            $("input[name='category[]']").on('change', bulkPriceValidate);
            window.bulkPriceValidate = bulkPriceValidate;
        }
    
    $("#redirect_type").on("change", function() {
        var static = $('option:selected', this).attr("data-static");
        $("#item_id").val('');
        if(static=='true') {
            $("#item_id").hide();
        } else {
            $("#item_id").show();
        }
    });

    $("#email_method").on("change", function() {
        $(".email-plugin-settings").hide();
        switch($(this).val()) {
            case 'smtp':
            case 'smtp_ssl':
            case 'smtp_tls':
                $("#smtp_settings").slideDown();
                break;
            default:
                $("#smtp_settings").slideUp();
        }
    });
    $("#es_t").on("change", function() {
        switch($(this).val()) {
            case '1':
                $("#es_auth_basic").hide();
                $("#es_auth_api").slideDown();
            break;
            case '0':
                $("#es_auth_basic").slideDown();
                $("#es_auth_api").hide();
            break;
        }
    });

    $("#fm-search-button").on("click", function() {
        var mode = $(this).attr("data-mode");
        var action = $(this).attr("data-action");
        var term = $('#fm-search-term').val();
        var token = $('.cc_session_token').val();
        $('#fm-search-term').val('');
        return fmSearch(mode, term, token);    
    }),

    $(".getFileSize").on("click",function() {
        var i = ADMIN_FILE;
        var time_out_text = $("#val_time_out_text").text();
        var parent = $(this).parent();
        var path = $(this).attr("data-path");
        
        time_out_text = time_out_text.replace("%s", "30"); // Backward compatible
        time_out_text = time_out_text.replace("%1$s", "30");
        parent.html('<i class="fa fa-spinner fa-spin fa-fw"></i>');

        $.ajax({
            dataType: "json",
            url: "./" + i,
            data: {
                _g: "xml",
                path: path,
                function: "filesize",
                action: "action"
            },
            success: function(r) {
                parent.html(r);
            },
            timeout: 30000
        }).fail( function(xhr, status ) {
            if(status == "timeout") {
                parent.html(time_out_text);
            }
        });
    });

    $("#bulk_price_target").on("change", function() {
        if($(this).val()=='categories') {
            $("#bulk_update_categories").show();
            $("#bulk_update_products").hide();
        } else {
            $("#bulk_update_categories").hide();
            $("#bulk_update_products").show();
        }
        $('input:checkbox').not('.cc-switch').prop("checked", false);
    });
    if ($("div.dropzone").length) {
        Dropzone.autoDiscover = false;
        var globalDropzoneUrl = $("div#dropzone_url").text();
        // Digital file manager allows any file type; images mode restricts to image MIME types.
        var isDigitalMode = /[?&]mode=digital(&|$)/.test(window.location.search);

        var dropzoneConfig = {
            // URL is set per-instance below (data-dropzone-url on each .dropzone
            // wins over the global #dropzone_url). The `processing` handler
            // re-applies the base + subdir on every upload.
            url: globalDropzoneUrl || '?_g=filemanager',
            acceptedFiles: isDigitalMode ? null : 'image/gif,image/jpeg,image/png,image/webp',
            init: function () {
                this.on("error", function(file, message) {
                    console.error("Dropzone Error:", message);
                });

                // Stash the server-returned file_ids on the parent picker so it
                // can auto-select the just-uploaded files once the queue empties.
                this.on("success", function (file, response) {
                    try {
                        var data = (typeof response === 'string') ? JSON.parse(response) : response;
                        if (!data || !Array.isArray(data.file_ids) || !data.file_ids.length) return;
                        var pickerEl = (this.element && this.element.closest) ? this.element.closest('.img-picker') : null;
                        if (!pickerEl) return;
                        pickerEl.__ccPendingUploadIds = (pickerEl.__ccPendingUploadIds || []).concat(data.file_ids);
                    } catch (e) {}
                });

                this.on("complete", function (file) {
                    if ($("div#imageset.fm-filelist").length) {
                        if (this.getUploadingFiles().length === 0 && this.getQueuedFiles().length === 0) {
                            var t = ADMIN_FILE;
                            $("div#imageset.fm-filelist").fileTree({
                                root: "/",
                                script: "./" + t,
                                group: '1',
                                name: 'imageset',
                                unique: false
                            });
                        }
                    }
                    // Picker hook: when the queue empties, fire a global so the
                    // image picker (products.index image tab) can refresh.
                    if (this.getUploadingFiles().length === 0 && this.getQueuedFiles().length === 0) {
                        if (typeof window.ccImagePickerOnUploadComplete === 'function') {
                            try { window.ccImagePickerOnUploadComplete(); } catch (e) {}
                        }
                    }
                });

                this.on("processing", function(file) {
                    // Per-instance URL: data attribute on the dropzone element
                    // wins over the global `#dropzone_url`. Subdir comes from
                    // either a scoped .img-picker__val-subdir (multi-picker
                    // pages) or the legacy global #val_subdir.
                    var $el = $(this.element);
                    var baseUrl = $el.attr('data-dropzone-url') || globalDropzoneUrl;
                    var subdir = '';
                    var $scoped = $el.closest('.img-picker').find('.img-picker__val-subdir');
                    if ($scoped.length) {
                        subdir = $scoped.text();
                    } else if ($("#val_subdir").length) {
                        subdir = $("#val_subdir").text();
                    }
                    this.options.url = baseUrl + (subdir ? '&subdir=' + encodeURIComponent(subdir) : '');
                });
            }
        };

        if (!isDigitalMode) {
            // Cap oversized image uploads to a maximum dimension BEFORE they reach the
            // server. This is purely an out-of-memory guard: GD allocates roughly
            // width*height*4 bytes when it decodes an image, so a huge-dimension image
            // (even a small file) can exhaust PHP's memory and crash thumbnail
            // generation. We downscale in the browser — on the user's machine — so the
            // server only ever receives bounded images. This runs for ALL image uploads.
            //
            // We deliberately do NOT transcode to a target format here: CubeCart
            // generates the display images server-side (classes/gd.class.php). Client
            // canvas transcoding is redundant and harmful — it re-compresses
            // already-optimised files (a 32kB JPEG can come back at 100kB+) and, for
            // WebP, silently falls back to a huge lossless PNG in browsers that can't
            // encode WebP. So within the cap we upload the original untouched, and when
            // we must downscale we keep the image's ORIGINAL format.
            var maxDim = 2000;

            // Pass-through for anything that isn't a real image (Thumbs.db,
            // .DS_Store, dragged folder placeholders, etc). Without this guard
            // the canvas path tries to decode them and can throw OOM.
            var isResizableImage = function(file) {
                return file && typeof file.type === 'string' && /^image\/(jpeg|png|webp|gif|bmp)$/i.test(file.type);
            };
            dropzoneConfig.transformFile = function(file, done) {
                if (!isResizableImage(file)) { done(file); return; }
                var reader = new FileReader();
                reader.onerror = function() { done(file); };
                reader.onload = function(event) {
                    var img = new Image();
                    img.onerror = function() { done(file); };
                    img.onload = function() {
                        // Within the cap (longest side <= maxDim): upload original untouched.
                        if (img.width <= maxDim && img.height <= maxDim) { done(file); return; }
                        // Downscale by the longest side so very tall/wide images are both covered.
                        var scale = maxDim / Math.max(img.width, img.height);
                        var width = Math.max(1, Math.round(img.width * scale));
                        var height = Math.max(1, Math.round(img.height * scale));
                        var canvas = document.createElement('canvas');
                        canvas.width = width;
                        canvas.height = height;
                        try {
                            canvas.getContext('2d').drawImage(img, 0, 0, width, height);
                        } catch (e) {
                            console.warn("drawImage failed, uploading original file.", e);
                            done(file);
                            return;
                        }
                        // Re-encode the downscaled image in its ORIGINAL format.
                        var srcMime = (file.type === 'image/jpg') ? 'image/jpeg' : file.type;
                        var srcQuality = (srcMime === 'image/png') ? undefined : 0.8;
                        canvas.toBlob(function(blob) {
                            // Bail to the original if encoding failed, produced nothing,
                            // or the browser fell back to a different format (e.g. WebP/GIF
                            // unsupported -> PNG) — which would ship a bloated/mislabeled file.
                            if (!blob || blob.size === 0 || (blob.type && blob.type !== srcMime)) {
                                done(file);
                                return;
                            }
                            done(blob);
                        }, srcMime, srcQuality);
                    };
                    img.src = event.target.result;
                };
                reader.readAsDataURL(file);
            };
        }

        // Init each dropzone individually so per-element settings (URL, mode)
        // can override the shared base config.
        $("div.dropzone").each(function() {
            var $el = $(this);
            if (this.dropzone) return; // already initialised (e.g. by dialog)
            var elUrl  = $el.attr('data-dropzone-url') || globalDropzoneUrl || '';
            var elDig  = /[?&]mode=digital(&|$)/.test(elUrl) || isDigitalMode;
            var cfg    = $.extend({}, dropzoneConfig, {
                url: elUrl || dropzoneConfig.url,
                acceptedFiles: elDig ? null : 'image/gif,image/jpeg,image/png,image/webp'
            });
            $el.dropzone(cfg);
        });
    }

    $(":input.required").on("blur", function() {
        $(this).attr("id"), "" == $(this).val().replace(/\s/i, "") ? $(this).addClass("required-error") : $(this).removeClass("required-error")
    }), $("select.certificate-delivery").on("change", function() {
        "m" == $(this).val() ? $("#gc-method-e").slideUp().find("input").removeClass("required") : $("#gc-method-e").slideDown().find("input").addClass("required")
    }), $("select#country-list, select.country-list").each(function() {
        if ("object" == typeof county_list) {
            var t = county_list[$(this).val()],
                e = $(this).attr("rel") && "country-list" != $(this).attr("id") ? "#" + $(this).attr("rel") : "#state-list";
            if ("object" == typeof t) {
                var a = $(e).val(),
                    n = document.createElement("select");
                if ($(e).replaceWith($(n).attr({
                        name: $(e).attr("name"),
                        id: $(e).attr("id"),
                        "class": $(e).attr("class")
                    })), $(this).attr("title")) {
                    var s = document.createElement("option");
                    $("select" + e).append($(s).val("0").text($(this).attr("title")))
                }
                for (i in t) {
                    var s = document.createElement("option");
                    $("select" + e).append(a == t[i].name || a == t[i].id ? $(s).val(t[i].id).text(t[i].name).prop("selected", true) : $(s).val(t[i].id).text(t[i].name))
                }
            } else $(this).hasClass("no-custom-zone") && $(e).prop('disabled', true).val($(this).attr("title"))
        }
    }).on("change", function() {
        if ("object" == typeof county_list) {
            var t = county_list[$(this).val()],
                e = $(this).attr("rel") && "country-list" != $(this).attr("id") ? "#" + $(this).attr("rel") : "#state-list";
            if ("object" == typeof t && "undefined" != typeof county_list[$(this).val()] && county_list[$(this).val()].length >= 1) {
                var i = $(e).val(),
                    a = document.createElement("select");
                if ($(e).replaceWith($(a).attr({
                        name: $(e).attr("name"),
                        id: $(e).attr("id"),
                        "class": $(e).attr("class")
                    })), $(this).attr("title")) {
                    var n = document.createElement("option");
                    $("select" + e).append($(n).val("0").text($(this).attr("title")))
                }
                for (var s = 0; s < t.length; s++) {
                    var n = document.createElement("option");
                    $("select" + e).append($(n).val(t[s].id).text(t[s].name))
                }
                if(i) {
                    $("select" + e + " > option[value=" + i + "]").prop("selected", true);
                }
            } else {
                var r = document.createElement("input"),
                    o = $(r).attr({
                        type: "text",
                        id: $(e).attr("id"),
                        name: $(e).attr("name"),
                        "class": $(e).attr("class")
                    });
                $(this).hasClass("no-custom-zone") && $(o).prop("disabled", true).val($(this).attr("title")), $(e).replaceWith($(o))
            }
        }
    }), $(document).on("click", ".fa-star-rating", function() {
        var v = $(this).data("value");
        $(this).closest("span").find("#rating_value").val(v);
        $(this).closest("span").find(".fa-star-rating").each(function() {
            $(this).toggleClass("fa-star", $(this).data("value") <= v).toggleClass("fa-star-o", $(this).data("value") > v)
        })
    }), $("a.preview").on("click", function() {
        return $("#img-preview").attr("src", $(this).attr("href")), !1
    }), $("a.delete, a.confirm, .submit_confirm, .install_confirm").on("click", function() {
        var t = $(this).attr("title");
        return "" != t ? confirm(t.replace(/\\n/gi, "\n")) : void 0
    }), $("input:password.strength").pstrength(), $("input:password.confirm").confirmPassword(), $(".sublist").hide(), $(".list-master").on("click", function() {
        $("#" + $(this).attr("rel")).toggle()
    }), $(".contentswitch:not(:input)").hide(), $(".contentswitch:input").on("click", function() {
        var t = $(this).val();
        $(".contentswitch:not(:input)").hide(), $("#" + t + ".contentswitch").show()
    }), $("input.contentswitch:radio").prop("checked", false).parent().hide(), $("#methods").hide(), $(".selector:input").on("change", function() {
        $("input.contentswitch:radio").prop("checked", false).parent().hide(), $(".contentswitch:not(:input)").hide();
        var t = $(this).val();
        if ("" != t) {
            var e = transactions[t].methods.split(",");
            $("input.contentswitch:radio").each(function() {
                for (i = 0; i < e.length; i++) e[i] == $(this).val() && ($(this).parent().show(), 1 == e.length && $(this).trigger("click")), $(".transaction-amount").val(transactions[t].amount), $("#methods").show()
            })
        }
    }), $(".section-content").hide(), $("select.section-select").on("change", function() {
        var t = $(this).val();
        $(".section-content").hide(), $("#" + t + ".section-content").show()
    });
    var a = {
        lensWidth: 250,
        lensHeight: 250,
        link: !0,
        delay: 250
    };
    if ($("a.magnify").magnify(a), $("a.gallery").on("mouseenter mouseleave", function() {
            var t = $(this).attr("id");
            "object" == typeof gallery_json && ($("a.magnify > img#preview").attr({
                src: gallery_json[t].medium
            }), $("a.magnify").attr({
                href: gallery_json[t].source
            }).off().magnify(a))
        }), $("a.colorbox").colorbox({
            photo: !0,
            slideshow: !0,
            slideshowAuto: !1
        }), $("a.colorbox_iframe").colorbox({
            iframe: !0,
            width: "80%",
            height: "80%"
        }), $("a.colorbox_inline").colorbox({
            inline: !0,
            width: "50%"
        }), $(".login-toggle").each(function() {
            $(".login-method:not(:first)").slideUp()
        }).on("click", function() {
            $(this).next(".login-method").is(":visible") || ($(".login-method:visible").slideUp(), $(this).next(".login-method").slideDown())
        }), $("div#basket_summary").exists() && $("form.addForm").on("submit", function() {
            if (t) return !1;
            var e = $(this).serialize(),
                i = $(this).attr("action").replace(/\?.*/, ""),
                a = $("div#basket_summary"),
                n = i.split("?");
            return i += n.length > 1 ? "&" : "?", $.ajax({
                url: i + "_g=ajaxadd",
                type: "POST",
                cache: !1,
                data: e,
                complete: function(t) {
                    t.responseText.match("Redir") ? window.location = t.responseText.substr(6) : (a.replaceWith(t.responseText), $("#gui_message").slideUp(), $(".animate_basket").effect("shake", {
                        times: 4,
                        distance: 3
                    }, 70))
                }
            }), !1
        }), $("#content_body").on("click", ".check-primary, .check-default", function() {
            var t = $(this).attr("rel");
            $("#" + t + ":checkbox").prop("checked", true).trigger("change")
        }), $("#content_body").on("click", ".check-default-currency", function() {
            var t = $(this).attr("rel");
            var h = $("#" + t);
            if (h.val() !== "1") {
                h.val("1").trigger("change");
            }
        }), $("#quickTour").on("click", function() {
            $("#navigation .submenu").show(), $("#joyrideTour").joyride()
        }), $("#rule-eu, #rule-rest").on("click", function(e) {
            // A rule assigned to the EU or the rest of the world needs no country.
            if($('#rule-rest').is(':checked') || $('#rule-eu').is(':checked')) {
                $("#country-region").hide();
            } else {
                $("#country-region").show();
            }
            
        }), $(document).on("click", "a.help-panel-trigger", function(e) {
            e.preventDefault();
            var url = $(this).attr("href");
            if (url && url !== "#") {
                $("#help-panel-iframe").attr("src", url);
                $("#help-panel").addClass("open");
                $("#help-panel-overlay").addClass("open");
            }
        }), $(document).on("click", "#help-panel-close, #help-panel-overlay", function(e) {
            e.preventDefault();
            $("#help-panel").removeClass("open");
            $("#help-panel-overlay").removeClass("open");
            $("#help-panel-iframe").attr("src", "about:blank");
        }), $("a.colorbox.paypal").colorbox({
            height: "433px",
            iframe: !0,
            scrolling: !1,
            width: "602px"
        }), $("a.colorbox.address-form").colorbox({
            href: "#address-form",
            inline: !0,
            innerHeight: "685px",
            innerWidth: "420px"
        }), $("#loading_content").hide(), $("input:file.multiple").MultiFile({
            max: 4,
            namePattern: "$name$i",
            remove: '<i class="fa fa-trash-o"></i>'
        }), $("textarea.fck").each(function() {
            // DEPRECATED (#4742). class="fck" is CKEditor 4, which has had no free security
            // fixes since 4.22.1. Core no longer uses it: its editor is <textarea class="cc-editor">
            // (admin.editor.js), and code is <textarea class="cc-code">. This is kept so that
            // extensions carry on working, and will be removed in a future major release.
            // CKEditor is only on the page where the server saw one of these.
            if (!$.fn.ckeditor) {
                return;
            }
            if (!window.ccFckWarned && window.console && console.warn) {
                window.ccFckWarned = true;
                console.warn('CubeCart: <textarea class="fck"> (CKEditor 4) is deprecated and will be removed in a future major release. Use class="cc-editor" instead: https://github.com/cubecart/v6/issues/4742');
            }
            var fck_lang = 'en';
            if($("#val_admin_lang").length) {
                fck_lang = $("#val_admin_lang").text().substr(0,2);
            }
            var t = {
                path: "includes/ckeditor/",
                fullPage: $(this).hasClass("fck-full"),
                selector: "textarea.fck",
                language: fck_lang
            };
            if ($(this).hasClass("fck-source")) {
                t.startupMode = 'source';
            }
            if ($(this).attr("data-fck-height")) {
                t.height = $(this).attr("data-fck-height");
            }
            $(this).ckeditor(t)
        }), $("div.fm-filelist").each(function() {
            var t = ADMIN_FILE;
            $(this).fileTree({
                root: "/",
                script: "./" + t,
                group: $(this).attr("rel"),
                name: $(this).attr("id")
            })
        }), !$("div.tab").exists()) {
        var n = $("div.tab_content:first").show().attr("id");
        $("#tab_" + n).addClass("tab-selected")
    }
    $("div.tab").each(function() {
        if ("" !== window.location.hash && $(window.location.hash).length > 0) {
            var t = window.location.hash,
                e = t;
            $("div.tab_content:not(" + t + ")").hide(), $("div.tab_content" + t).show(), $("#tab_" + t.replace("#", "")).addClass("tab-selected")
        } else {
            $("div.tab_content:not(:first)").hide();
            var t = $("div.tab_content:first").show().attr("id"),
                e = "#" + t;
            $("#tab_" + t).addClass("tab-selected")
        }
        if ($("#wikihelp").exists()) {
            var i = $("#wikihelp").attr("href"),
                a = i.split("#");
            $("#wikihelp").attr("href", a[0] + e)
        }
        // Mirror the tab anchor into the clear-cache link so a page-load (i.e.
        // user hasn't clicked any tab yet) returns to the same tab after clearing.
        if ($("#clear_cache_master").length) {
            var ccHref = $('#clear_cache_master a').attr('href') || '';
            var ccBase = ccHref.split('#');
            $('#clear_cache_master a').attr('href', ccBase[0] + e);
        }
        ccSyncActionTabs(e);
        ccSetPreviousTab(e), window.scrollTo(-81, 0)
    }).on("click", function() {
        var t = $(this).children("a").attr("href");
        var e = 0;
        if(t.startsWith("#")) {
            e = t.length > 1 ? $(t).height() : 0;
        }
        // Only mirror the in-page tab anchor into the clear-cache link — external
        // tabs (Clear log etc.) carry full URLs which would otherwise corrupt
        // the clear-cache href.
        if (t && t.charAt(0) === '#' && $("#clear_cache_master").length) {
            var cc = $('#clear_cache_master a').attr('href');
            var ccp = cc.split("#");
            $('#clear_cache_master a').attr('href', ccp[0] + t);
        }
        if (t && t.charAt(0) === '#') ccSyncActionTabs(t);
        if ($("#navigation").height() < e && $("#page_content").css('min-height',e + 100 +'px'), "#sidebar" == t) return $("#sidebar_control").trigger("click"), !1;
        if (t.match(/^#/)) {
            if (document.location.hash = t, $(".tab").removeClass("tab-selected"), $(this).addClass("tab-selected"), $("div.tab_content").hide(), t.length > 1 && $(t).show(), window.scrollTo(-81, 0), ccSetPreviousTab(t), $("#wikihelp").exists()) {
                var i = $("#wikihelp").attr("href"),
                    a = i.split("#");
                $("#wikihelp").attr("href", a[0] + t)
            }
            return !1
        }
    }), $("select.select-skin").each(function() {
        var t = $(this).siblings("select.select-style"),
            e = $(this).siblings("input[type=hidden].default-style").val();
        if (json_skins[$(this).val()])
            for (value in json_skins[$(this).val()]) {
                var i = json_skins[$(this).val()][value],
                    a = document.createElement("option");
                $(a).val(value).text(i).addClass("dynamic"), value == e && $(a).prop("selected", true), $(t).append(a)
            } else $(this).hasClass("no-drop") && $(t).hide();
        $(this).on("change", function() {
            if ($(t).children("option.dynamic").remove(), json_skins[$(this).val()]) {
                for (value in json_skins[$(this).val()]) {
                    var e = json_skins[$(this).val()][value],
                        i = document.createElement("option");
                    $(i).val(value).text(e).addClass("dynamic"), $(t).append(i)
                }
                $(t).show()
            } else $(this).hasClass("no-drop") && $(t).hide()
        })
    }), $("select.select-skin-mobile").each(function() {
        var t = $(this).siblings("select.select-style-mobile"),
            e = $(this).siblings("input[type=hidden].default-style-mobile").val();
        if (json_skins[$(this).val()])
            for (value in json_skins[$(this).val()]) {
                var i = json_skins[$(this).val()][value],
                    a = document.createElement("option");
                $(a).val(value).text(i).addClass("dynamic"), value == e && $(a).prop("selected", true), $(t).append(a)
            } else $(this).hasClass("no-drop") && $(t).hide();
        $(this).on("change", function() {
            if ($(t).children("option.dynamic").remove(), json_skins[$(this).val()]) {
                for (value in json_skins[$(this).val()]) {
                    var e = json_skins[$(this).val()][value],
                        i = document.createElement("option");
                    $(i).val(value).text(e).addClass("dynamic"), $(t).append(i)
                }
                $(t).show()
            } else $(this).hasClass("no-drop") && $(t).hide()
        })
    }), $("span.editable").each(function() {
        "" == $(this).html() && $(this).html("&nbsp;")
    }), $("span.editable").each(function() {
        $(this).attr("title", "Click to edit")
    }).on("click", function() {
        var t = $(this).html();
        ("<em>null</em>" == t || "\u00a0" == t) && (t = "");
        var e = $(this).attr("name"), s = $(this).attr("style"), i = $(this).attr("class");
        if ($(this).hasClass("select")) {
            var a = document.createElement("select");
            $.each(select_data, function(t, e) {
                $(a).append('<option value="' + t + '">' + e + "</option>")
            }), $(a).children(":contains(" + t + ")").prop("selected", true)
        } else {
            var a = document.createElement("input");
            $(a).attr({
                type: "text",
                value: t
            }).addClass(i)
        }
        $(a).addClass("textbox"), $(a).attr("name", e), $(a).attr("style", s), $(this).replaceWith(a)
    }), $(".reorder-list").sortable({
        axis: "y",
        handle: "a.handle",
        opacity: .7,
        placeholder: "reorder-position",
        placeholderElement: "> tr",
        revert: !0,
        scroll: !0,
        helper: function(e, tr) {
            var $orig = tr.children();
            var $helper = tr.clone();
            $helper.children().each(function(i) {
                $(this).width($orig.eq(i).outerWidth());
            });
            $helper.width(tr.closest("table").outerWidth());
            return $helper;
        },
        update: function() {
            ccWriteOrder(this);
        }
    }), $(".revert").each(function() {
        var t = $(this).attr("rel");
        "0" == $("#defined_" + t).val() ? $("#row_" + t).addClass("list-changed") : $("#string_" + t).val() != $("#default_" + t).val() ? $("#row_" + t + " td").addClass("custom-phrase") : $(this).hide()
    }).on("click", function() {
        var t = $(this).attr("rel"),
            e = $("#default_" + t).val();
        $('<input>').attr({
                    type: 'hidden',
                    id: 'delete_' + t,
                    name: 'delete['+t+']',
                    value: true
        }).appendTo('form#edit_phrases');
        return $("#string_" + t).val(e), $("#row_" + t + " td").removeClass("custom-phrase"), $(this).hide(), $("#string_" + t).prop("disabled", false), $("#string_" + t).addClass("reverted"), !1
    }), $("td.phrase_row").on("click", function() {
        var t = $(this).attr("rel");
        $("#"+t).prop("disabled", false).trigger("focus");
    }), $(".editable_phrase").on("focusout", function() {
        var t = $(this).attr("rel");
        $(this).val() != $("#default_" + t).val() ? ($("#row_" + t + " td").addClass("custom-phrase"), $("#revert_" + t).show(), $("#delete_" + t).remove()) : ($("#row_" + t + " td").removeClass("custom-phrase"), $("#revert_" + t).hide(),$('<input>').attr({type: 'hidden',id: 'delete_' + t,name: 'delete['+t+']',value: true}).appendTo('form#edit_phrases'))
    }), $("input.ajax").autocomplete({
        timeout: 5e3,
        ajax_get: ajaxSuggest,
        callback: ajaxSelected
    }), $("select.field_select").each(function() {
        // An option the page marked as selected stays selected and its section shows
        // (Product Options reopens the group you were editing); otherwise start on the first.
        var $targets = $(this).parent().parent().find(".field_select_target");
        if ($(this).find("option[selected]").length && "" != $(this).val() && $("#" + $(this).attr("rel") + $(this).val()).length) {
            var $picked = $("#" + $(this).attr("rel") + $(this).val());
            $targets.hide(), $picked.show(), $picked.attr("rel") && $("#" + $picked.attr("rel")).show();
        } else {
            $(this).find("option:first").prop("selected", true), $targets.not(":first").hide();
        }
        if ("select_group_id" == $(this).attr("id")) {
            var t = $("option:selected", $(this)).val();
            $("#attr_source").attr("name", "add_attr[" + t + "]"), $("#group_target").attr("target", "group_" + t)
        }
    }).on("change", function() {
        if ("select_group_id" == $(this).attr("id")) {
            var t = $("option:selected", $(this)).val();
            $("#attr_source").attr("name", "add_attr[" + t + "]"), $("#group_target").attr("target", "group_" + t)
        }
        if ($(this).parent().parent().find(".field_select_target").hide(), "" != $(this).val()) {
            var e = "#" + $(this).attr("rel") + $(this).val();
            $(e).show(), $("#" + $(e).attr("rel")).show()
        }
    }), $.datepicker.setDefaults({
        changeMonth: !0,
        constrainInput: !0,
        dateFormat: "yy-mm-dd",
        hideIfNoPrevNext: !0,
        onSelect: function(t) {
            var e = t.split("-", 3);
            $(this).nextAll("input.date:first").datepicker("option", "minDate", new Date(e[0], e[1] - 1, e[2]))
        },
        showStatus: !1
    }), $("input.date").datepicker(), window.scrollTo(0, 0);
    var s = $("#navigation").height(),
        r = $("#page_content").height();
    s > r && $("#page_content").css('min-height',s + 100 +'px');
    ccLegacyCheckboxWrap();
    
    if($(".fm-item-list").length>0) {
        $("#filemanager .list-filesize").show();
    } else {
        $("#filemanager .list-filesize").hide();
    }
    $("#filemanager .toggle span").on("click", function() {
        var size = $(this).attr("class");
        $.cookie('cc_fm_size', size, {expires: 365});
        // Switching into or out of list view changes the server-rendered markup
        // (grid <div>s vs <table>), so reload to pick up the new layout.
        var wasList = $("#filemanager .toggle span.list").hasClass("active");
        if (size === 'list' || wasList) {
            location.reload();
            return;
        }
        $("#filemanager .fm-item").removeClass('fm-item-xlarge fm-item-large fm-item-medium fm-item-small fm-item-list');
        $("#filemanager .fm-item").addClass('fm-item-'+size);
        $("#filemanager .toggle span").removeClass("active");
        $(this).addClass("active");
        $("#page_content").height($("#fm-wrapper"));
    });
    var fm_size = $.cookie('cc_fm_size');
    // xlarge was retired; migrate any stale cookie value to large.
    if (fm_size === 'xlarge') { fm_size = 'large'; $.cookie('cc_fm_size', 'large', {expires: 365}); }
    if(fm_size === undefined) {
        $("#filemanager .toggle span.medium").addClass("active");
    } else {
        $("#filemanager .toggle span."+fm_size).addClass("active");
    }
    lazyload();

    // Switch to the correct tab when a required field inside a hidden tab fails validation
    document.addEventListener('invalid', function(e) {
        var $tab = $(e.target).closest('.tab_content');
        if ($tab.length && $tab.is(':hidden')) {
            var id = $tab.attr('id');
            $('div.tab_content').hide();
            $tab.show();
            $('.tab').removeClass('tab-selected');
            $('#tab_' + id).addClass('tab-selected');
        }
    }, true);

    // Packaging box add
    $('#pkg-add-btn').on('click', function(e) {
        e.preventDefault();
        var name = String($('#pkg_name').val() || '').trim();
        var l    = parseFloat($('#pkg_l').val()) || 0;
        var w    = parseFloat($('#pkg_w').val()) || 0;
        var h    = parseFloat($('#pkg_h').val()) || 0;
        if (!name || !l || !w || !h) return false;
        var $list = $('#packaging-list');
        var idx   = parseInt($list.data('next-index'), 10) || 0;
        $list.data('next-index', idx + 1);
        var unit = String($('#packaging-dim-unit').text() || '').trim();
        var esc  = function(s) { return $('<div>').text(s).html(); };
        var row = '<div class="packaging-row">' +
            '<span class="actions"><a href="#" class="remove dynamic" title="Delete">' +
            '<i class="fa fa-trash"></i></a></span>' +
            '<input type="text" name="packaging_boxes[' + idx + '][name]" value="' + esc(name) + '" class="textbox" style="width:150px"> ' +
            '<input type="text" name="packaging_boxes[' + idx + '][l]" value="' + l + '" class="textbox" size="5"> &#215; ' +
            '<input type="text" name="packaging_boxes[' + idx + '][w]" value="' + w + '" class="textbox" size="5"> &#215; ' +
            '<input type="text" name="packaging_boxes[' + idx + '][h]" value="' + h + '" class="textbox" size="5"> ' +
            unit + '</div>';
        $list.append(row);
        $('#pkg_name, #pkg_l, #pkg_w, #pkg_h').val('');
        return false;
    });

    // TOTP QR code
    var $qr = $('#totp-qr');
    if ($qr.length) {
        var totpUri = $qr.data('uri');
        if (totpUri && typeof QRCode !== 'undefined') {
            new QRCode($qr[0], {text: totpUri, width: 180, height: 180, correctLevel: QRCode.CorrectLevel.M});
        }
    }
});
var new_option = 0,
    data = !1;
if (!addresses || "object" != typeof addresses) var addresses = new Object;
var options_added = 0;
$("#inventory-list").on("change", "select.options_calc", function() {
    productOptionPrices($(this).parent().attr("rel"))
}), $("#inventory-list").on("focusout", ".text_calc", function() {
    productOptionPrices($(this).parent().attr("rel"))
});
var inline_add_offset = 0;
$('a.add, a.inline-add, input[type="button"].add').on("click", function() {
    function t(t, e, i) {
        t.hasClass("before") ? e.before(i) : t.hasClass("after") ? e.after(i) : e.append(i)
    }
    var e = $(this).attr("target"),
        i = $(this).parents(".inline-add:first"),
        a = $(i).next(".inline-source"),
        n = new Array,
        s = !0;
    $('#'+e+' .form-none').hide();    
    if ($(".inline-add").removeClass("highlight"), $(":input", i).each(function() {
            $(this).removeClass("required-error");
            var t = $(this).attr("rel"),
                e = $(this).val();
            $(this).hasClass("not-empty") && e == $(this).attr("original") && ($(this).on("change", function() {
                $(this).val() != $(this).attr("original") && $(this).removeClass("required-error")
            }).addClass("required-error"), s = !1), n[t] = e
        }), 0 == s) return !1;
    if ($(i).removeClass("highlight"), 1 == $(a).length) {
        var r = $(a).attr("name"),
            o = $(a).clone(!0).attr({
                name: ""
            }).removeAttr("id").removeClass("inline-source"),
            l = ADMIN_FILE;
        $(i).find(":input").each(function() {
            var t, e = $(this).attr("rel"),
                i = $(this).val();
            if ($(this).is("select")) var a = $(this).find("option:selected").text();
            else var a = $(this).val();
            "product_id" == e && i > 0 ? $.ajax({
                url: "./" + l,
                type: "GET",
                cache: !1,
                data: {
                    _g: "xml",
                    type: "prod_options",
                    q: i,
                    function: "template"
                },
                complete: function(e) {
                    t = e.responseText.split("inv[]").join("inv_add[" + (inline_add_offset - 1) + "]"), t = t.split('rel=""').join('rel="' + (inline_add_offset - 1) + '"'), $(o).find("[rel=product_options]").html(t)
                }
            }) : "price" == e && $(o).find(":input[rel=" + e + "]").attr("id", inline_add_offset + "_price"), $(o).find(":input[rel=" + e + "]").val(i).attr({
                name: r + "[" + inline_add_offset + "][" + e + "]",
                original: i
            }), $(o).find("[rel=" + e + "]:not(:input)").text(a)
        }), $(i).find(":input").each(function() {
            $(this).val($(this).attr("original"))
        })
    } else {

        var fields_ok = true;
        $(this).parents("div:first,tr:first").find(".add:input").each(function() {
            if($(this).prop("required") && $(this).val()=='') {
                $(this).addClass('required-error');
                $(this).on("click", function(){$(this).removeClass('required-error')});
                fields_ok = false;  
            }
        });

        if(!fields_ok) {
            return false;
        }

        var o = document.createElement("div"),
            c = document.createElement("span"),
            d = document.createElement("a"),
            h = document.createElement("i");
    
        $('input[name="add_div_class"]') && $(o).addClass($('input[name="add_div_class"]').val()), $(h).attr({
            "class": "fa fa-trash"
        }), $(d).attr({
            href: "#"
        }).addClass("remove dynamic").append(h), $(c).addClass("actions").append(d), $(this).parents("div:first,tr:first").find(".add:input").each(function() {

            if ($(this).hasClass("display")) {
                "" == $(this).val() && (s = !1);
                var t = $(this).is("select") ? $(this).find(":selected").text() : "<strong>" + $(this).val() + "</strong>";
                $(o).append(t)
            }
            if ($(this).hasClass("clear_field")) {
                $(this).val('');
            }
            if ($(this).attr("name")) {
                var e = document.createElement("input");
                $(e).attr({
                    type: "hidden",
                    name: $(this).attr("name"),
                    value: $(this).val()
                }), $(o).append(e)
            }

            $.fn.colorbox.close()
            
            //$(this).val("")
        }), $(o).prepend(c)
    }
    return 1 == s && e.length > 1 && 1 == $("#" + e).length ? t($(this), $("#" + e), o) : $(i).before(o), $(o).closest("[data-cc-row-list]").trigger("cc:rows-changed"), $(".update-subtotal input.number").trigger("change"), inline_add_offset++, $(".dymanic_none").hide(), !1
}), $("a.duplicate").on("click", function() {
    var t = $(this).attr("rel"),
        e = $(this).attr("target").length >= 1 ? $(this).attr("target") : "";
    return $("." + t + ":input").each(function() {
        var t = $("#" + e + $(this).attr("id"));
        $(t).val($(this).val()), "sum_country" == $(this).attr("id") && $(t).trigger("change")
    }), !1
}), $("#search-placeholder").on("click", function() {
    $(document).on("keyup", function(e) {
        if (e.key === "Escape") {
            $("#sidebar_contain").animate({ left: "-340px"});
        }
    });
    $('.sidebar_content input#customer_id').trigger('focus');
    $("#sidebar_contain").animate({
        left: "0px"
    });
}), $("#sidebar_contain").on("mouseleave", function() {
    if(!$(".jqac-menu").length) {
        return $(this).animate({
            left: "-340px"
        })
    , !1
    }
}), $("div#tab_sidebar").on("click", function() {
    var t = $("#sidebar_contain"),
        e = t.position();
    return t.animate(0 == e.left ? {
        left: "-340px"
    } : {
        left: "0px"
    }), !1
}), $(".option-edit").on("click", function() {
    var t = $(this).attr("rel"),
        e = $("#data_" + t).val().split("|");
    $("#opt_assign_id").val(t), $("#opt_mid").val(e[0]), $("#opt_price").val(e[1]), $("#opt_weight").val(e[2]), $("#opt_stock").val(e[3]), $(this).parent().parent().remove()
}), $(".fa-trash.disabled, .title_alert").on("click", function() {
    alert($(this).attr("title"))
}), $("input#product_code").on("keyup", function() {
    var n = $("input#product_code").val().length > 0 ? '0' : '1';
    $("input#product_code_auto").val(n).trigger("change");
}), $("input#product_code_auto").on("click", function() {
    var t = $("input#product_code_old").val(),
        e = $("input#product_code").val();
    e.length > 0 ? ($("input#product_code_old").val(e), $("input#product_code").val("")) : $("input#product_code").val(t)
}), $("#gui_message").on("click", ".gui_message_close", function() {
    var t = $(this).parent();
    t.siblings("div:visible").length ? t.slideUp() : $("#gui_message").slideUp()
}), $("#cat_general").on("change", "#cat_name", function() {
    $("#cat_general").on("click", "#cat_save", function() {
        return $("#dialog-seo").dialog({
            modal: !0,
            buttons: {
                Yes: function() {
                    $(this).dialog("close"), $("#gen_seo").val("1"), document.cat_form.submit()
                },
                No: function() {
                    $(this).dialog("close"), document.cat_form.submit()
                }
            }
        }), !1
    })
}), $("#cat_general").on("change", "#parent", function() {
    $("#cat_general").on("click", "#cat_save", function() {
        return $("#dialog-seo").dialog({
            modal: !0,
            buttons: {
                Yes: function() {
                    $(this).dialog("close"), $("#gen_seo").val("1"), document.cat_form.submit()
                },
                No: function() {
                    $(this).dialog("close"), document.cat_form.submit()
                }
            }
        }), !1
    })
}), $(".select_url").on("change", function() {
    $location = document.URL.replace(/&?page=[0-9]/, ""), -1 != $location.indexOf("cat_id") && ($location = removeVariableFromURL($location, "cat_id")), "any" != $(this).val() && ($location = $(this).val()), window.location.replace($location)
}), $("select.address-list").on("change", function() {
    var t = $(this).val(),
        e = addresses[t],
        i = "" == $(this).attr("rel") ? "sum" : $(this).attr("rel"),
        a = null,
        n = i.indexOf(":");
    n > 1 && (a = i.split(":"));
    for (var s in e)
        if (e[s] = jQuery.trim(e[s]), null != a)
            for (j = 0; j < a.length; j++) updateAddressValues(a[j], s, e);
        else updateAddressValues(i, s, e)
}),
$(".fm_location").on("click", function() {
    localStorage.setItem('fm_folder_href', $(this).attr('href'))
});
/* Open the shared image-picker in a modal dialog (single-select, pick-and-close
   mode). Caller passes an `onPick` callback that receives {file_id, filename,
   filepath, thumb} and is responsible for closing the dialog when ready
   (typically: write back to inputs, then $.colorbox.close()). */
function ccOpenImagePickerDialog(opts) {
    opts = opts || {};
    if (typeof window.CCImagePicker === 'undefined') return;
    var html = '<div class="cc-option-picker-host">'
             + window.CCImagePicker.renderHtml({
                  single: true,
                  pickAndClose: true,
                  storageKey: opts.storageKey || 'image_dialog',
                  placeholder: '',
                  newDirLabel: 'New folder',
                  uploadNote: 'Drop image files here to upload.'
               })
             + '</div>';
    $.colorbox({
        title: opts.title || 'Select image',
        html: html,
        width: '90%',
        height: '85%',
        onComplete: function() {
            var root = document.querySelector('.cc-modal__body .img-picker[data-cc-image-picker]');
            if (!root) return;
            window.CCImagePicker.init();
            root.addEventListener('cc:image-picked', function(ev) {
                if (typeof opts.onPick === 'function') {
                    try { opts.onPick(ev.detail || {}); } catch (e) { if (window.console) console.error(e); }
                }
            });
            // The dialog's <div.dropzone> is injected after admin.js's page-load
            // init ran, so initialise it here. Posts to filemanager (no product
            // assignment), reads the active folder from the picker's val-subdir.
            if (typeof Dropzone !== 'undefined') {
                var dzEl = root.querySelector('.dropzone');
                var $valSubdir = $(root).find('.img-picker__val-subdir');
                if (dzEl && !dzEl.dropzone) {
                    new Dropzone(dzEl, {
                        url: '?_g=filemanager',
                        acceptedFiles: 'image/gif,image/jpeg,image/png,image/webp',
                        init: function() {
                            var dz = this;
                            dz.on('processing', function() {
                                var sub = ($valSubdir.text() || '').replace(/\/+$/, '');
                                dz.options.url = '?_g=filemanager' + (sub ? '&subdir=' + encodeURIComponent(sub) : '');
                            });
                            dz.on('complete', function() {
                                if (dz.getUploadingFiles().length === 0 && dz.getQueuedFiles().length === 0) {
                                    if (typeof window.ccImagePickerOnUploadComplete === 'function') {
                                        try { window.ccImagePickerOnUploadComplete(); } catch (e) {}
                                    }
                                }
                            });
                        }
                    });
                }
            }
        }
    });
}
window.ccOpenImagePickerDialog = ccOpenImagePickerDialog;

/* Per-option image picker: opens the shared dialog and writes the chosen
   file_id + thumb URL back to the option row's hidden inputs. */
$(document).on('click', '.choose_option_img', function() {
    var $sel = $(this);
    var assign_id = $sel.attr('rel');
    if (!assign_id) return;
    ccOpenImagePickerDialog({
        title: 'Choose option image',
        storageKey: 'option_dialog',
        onPick: function(d) {
            $('#option_image_id_'  + assign_id).val(d.file_id || 0);
            $('#option_image_preview_' + assign_id).attr('src', d.thumb || '');
            $('#remove_image_id_'  + assign_id).show();
            $('#selector_image_id_' + assign_id).hide();
            $.colorbox.close();
        }
    });
});

/* Same picker for the "add new option" entry row. Stores the chosen file_id
   in #opt_image_id (carried into the cloned row by optionAdd's data-loop) and
   shows a thumb preview on the placeholder icon's spot. */
$(document).on('click', '.choose_option_img_new, #opt_image_preview', function() {
    ccOpenImagePickerDialog({
        title: 'Choose option image',
        storageKey: 'option_dialog',
        onPick: function(d) {
            $('#opt_image_id').val(d.file_id || 0);
            $('#opt_image_preview').attr('src', d.thumb || '').show();
            $('#opt_image_chooser').hide();
            $.colorbox.close();
        }
    });
});
/* When optionAdd finishes appending a row, reset the chooser back to its
   placeholder so the next option starts blank. */
$(document).on('click', 'a[onclick^="optionAdd("]', function() {
    setTimeout(function() {
        $('#opt_image_id').val('');
        $('#opt_image_preview').attr('src', '').hide();
        $('#opt_image_chooser').show();
    }, 0);
});

/* CKEditor "Browse Server" override: replace the popup-window file browser
   with the shared image-picker dialog. Hooks the image dialog's browse button
   onClick and writes the chosen file's source URL into the URL field. */
if (typeof CKEDITOR !== 'undefined') {
    CKEDITOR.on('dialogDefinition', function(ev) {
        if (ev.data.name !== 'image') return;
        var def = ev.data.definition;
        var infoTab = def.getContents('info');
        if (!infoTab) return;
        var browseBtn = infoTab.get('browse');
        if (browseBtn) {
            browseBtn.hidden = false;
            browseBtn.onClick = function() {
                var ckDialog = this.getDialog();
                ccOpenImagePickerDialog({
                    storageKey: 'ckeditor_dialog',
                    onPick: function(d) {
                        var path = (d.filepath || '') + (d.filename || '');
                        var url  = 'images/source/' + path;
                        var urlEl = ckDialog.getContentElement('info', 'txtUrl');
                        if (urlEl) urlEl.setValue(url);
                        $.colorbox.close();
                    }
                });
            };
        }
        // Storefronts are responsive, so width/height attrs override the skin's
        // `max-width:100%; height:auto` rules. We don't hide the dialog fields
        // (CKEditor uses them for the live preview), but the output filter
        // below strips them from the saved HTML.
    });

    // Strip width/height attributes AND inline width/height styles from every
    // <img> in the editor's serialised output so the responsive front-end CSS
    // (`max-width:100%; height:auto`) can size images naturally.
    //
    // Important gotcha: CKEditor's parser splits `style="..."` into a
    // separate `el.styles` map BEFORE filter rules run, so the style
    // declarations don't live in `el.attributes.style`, they live in
    // `el.styles.width` / `el.styles.height` (note: with `allowedContent = true`
    // ACF is off and no `el.styles` map is built, so that half is inert today).
    //
    // Editors flagged `fck-keep-image-size` opt out. Email and invoice
    // templates are fixed-layout HTML: Outlook and Gmail ignore responsive CSS,
    // and an invoice is printed, so those images need explicit dimensions and
    // must round-trip through the editor untouched.
    CKEDITOR.on('instanceReady', function(ev) {
        var ed = ev.editor;
        if (!ed.dataProcessor || !ed.dataProcessor.htmlFilter) return;
        if (ed.element && ed.element.hasClass('fck-keep-image-size')) return;
        ed.dataProcessor.htmlFilter.addRules({
            elements: {
                img: function(el) {
                    if (el.attributes) {
                        delete el.attributes.width;
                        delete el.attributes.height;
                    }
                    if (el.styles) {
                        delete el.styles.width;
                        delete el.styles.height;
                    }
                }
            }
        });
    });
}
$(".remove_option_img").on("click", function(a) {
    var assign_id = $(this).attr("rel");
    $('#option_image_id_'+assign_id).val(0);
    $('#option_image_preview_'+assign_id).attr('src','data:image/gif;base64,R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs=');
    $('#remove_image_id_'+assign_id).hide();
    $('#selector_image_id_'+assign_id).show();
});

$("a.select").on("click", function(a) {
    var t = $(this).attr("href"),
        i = $(this).attr("rel"),
        e = $("#ckfuncnum").val();
    if($(this).hasClass('options')) {
        a.preventDefault();
        window.opener.postMessage({path: t, image_id: i}, "*");
        window.close();
        return;
    } else {
    return window.opener.CKEDITOR.tools.callFunction(e, t), window.close(), !1
    }
}), $("#discount_type, .lineprice").on("change", function() {
    $(".update-subtotal input.number").trigger("change")
}), $(".update-subtotal input.number").on("change", function() {
    updateOrderTotals($(this))
}), $(document).on("change", ".tax-chooser", function() {
    // Pre-fill the amount input with goods*subtotal*percent + shipping*percent
    // when a tax/tariff is picked. Approximate (no per-line exclusions); user
    // can edit before clicking + or accept and add.
    var $opt = $(this).find("option:selected");
    var pct = parseFloat($opt.attr("data-percent"));
    if (!isFinite(pct) || pct <= 0) return;
    var goodsFlag = parseInt($opt.attr("data-goods"), 10) === 1 ? 1 : 0;
    var shipFlag  = parseInt($opt.attr("data-shipping"), 10) === 1 ? 1 : 0;
    var subtotal = parseFloat($("#subtotal").val()) || 0;
    var shipping = parseFloat($("#shipping").val()) || 0;
    var base = subtotal * goodsFlag + shipping * shipFlag;
    var amount = Math.round(base * pct) / 100;
    $(this).closest("tr").find("input[rel='amount']").val(amount.toFixed(2));
}), $("body").on("click", "a.remove", function() {
    var t = $(this).attr("title"),
        e = $(this).attr("rel"),
        i = $(this).attr("href"),
        a = $(this).attr("name");
    if ("" != t && !confirm(t)) return !1;
    if (e && !$(this).hasClass("dynamic")) {
        var n = document.createElement("input");
        $(n).attr({
            type: "hidden",
            name: a + "[]"
        }).val(e), $(this).parents("form:first").append(n)
    } else pageChanged(this);
    if ("inv_remove" == a && $(this).parents("form:first").append('<input type="hidden" name="inv_remove[]" value="' + i.substring(1) + '" />'), $(this).hasClass("tr")) var s = $(this).parents("tr:first");
    else var s = $(this).parents("tr:first,div:first:not(.tab_content)");
    var $rowList = $(s).closest("[data-cc-row-list]");
    return $(s).remove(), $rowList.trigger("cc:rows-changed"), $(".update-subtotal input.number").trigger("change"), !1
}), $("a.refresh").on("click", function() {
    return $(".update-subtotal input.number").trigger("change"), !1
});
$("form:not(.ignore-dirty)").dirty({preventLeaving:true});

function pageChanged(t) {
    var e = $(t).parents("form:first");
    if (1 == e.length) {
        if (void 0 !== e.attr("title")) var i = e.attr("title"),
            a = i.length > 1 ? i : "";
        e.hasClass("no-change") || (window.onbeforeunload = function() {
            return a
        })
    }
}

function getSEODestination() {
    var item_id = $("#item_id").val();
    var type = $("#redirect_type").val();
    var a = ADMIN_FILE;
    var error_text = $("#val_error_not_found").text();
    $.getJSON("./" + a, {
        _g: "xml",
        item_id: item_id,
        type: type,
        function: "seopath"
    }, function(t) {
        if(t.length) {
            $('#destination').html(t);
            $("#redir_submit").prop('disabled', false);
        } else {
            $('#destination').html(error_text);
            $("#redir_submit").prop('disabled', true);
        }
    });
}

function removeVariableFromURL(t, e) {
    var i = String(t),
        a = new RegExp("\\?" + e + "=[^&]*&?", "gi");
    return i = i.replace(a, "?"), a = new RegExp("\\&" + e + "=[^&]*&?", "gi"), i = i.replace(a, "&"), i = i.replace(/(\?|&)$/, ""), a = null, i
}

function updateAddressValues(t, e, i) {
    "country" == e ? ($("#" + t + "_" + e + " option").filter(function() {
        if($(this).text()==i[e]) {
            $("#" + t + "_" + e).val($(this).val());
            return;
        }
    }).first().prop("selected", true), $("#" + t + "_" + e).trigger("change"), !$("#" + t + "_state").is("select") ? $("#" + t + "_state").val(i.state) : $("#" + t + "_state option").filter(function() {
        if(i.state == $(this).text()) {
            $("#" + t + "_" + "state").val($(this).val());
            return;
        }
    }).prop("selected", true)) : "state" != e && $("#" + t + "_" + e).val(i[e])
}

function inlineRemove(t) {
    var e = $(t).attr("title"),
        i = $(t).attr("rel"),
        a = ($(t).attr("href"), $(t).attr("name"));
    if ("" != e && !confirm(e)) return !1;
    if (i && !$(t).hasClass("dynamic")) {
        var n = document.createElement("input");
        $(n).attr({
            type: "hidden",
            name: a + "[]"
        }).val(i), $(t).parents("form:first").append(n)
    } else pageChanged(t);
    var s = $(t).parents("tr:first,div:first:not(.tab_content)").get(0);
    return $(s).remove(), !1
}

function optionAdd(t, e) {
    var e = $("#" + e),
        t = $("#" + t),
        a = $("#opt_mid :selected").parent().attr("label"),
        n = $("#opt_mid :selected").text(),
        s = "undefined" == typeof a ? n : "<strong>" + a + "</strong>: " + n,
        r = $("#opt_mid").val();
    if ("" != r && 0 != r) {
        var o = $(t).clone();
        $(o).find(".name").append(s).find("input").first().val(r).prop('disabled', false);
        var l = $("input.data");
        for (i = 0; i < l.length; i++) {
            var c = $(l[i]).attr("rel"),
                d = "" == $(l[i]).val() ? "0" : $(l[i]).val(),
                h = $(o).find("." + c).find("input").first();
            "matrix_include" == c ? h.prop('disabled', false).trigger("change").attr("name", "option_add[" + c + "][" + options_added + "]") : "set_enabled" == c ? h.prop('disabled', false).val(1).trigger("change").attr("name", "option_add[" + c + "][" + options_added + "]") : "default" == c || "negative" == c || "absolute_price" == c ? (h.prop('disabled', false), $(l[i]).is(":checked") && (h.prop("checked", true), $(l[i]).prop('checked', false)), h.attr("name", "option_add[" + c + "][" + options_added + "]")) : "image_id" == c ? (h.val(d).prop('disabled', false).attr("name", "option_add[" + c + "][" + options_added + "]"), parseInt(d, 10) > 0 && $(o).find("." + c).append('<img src="' + ($("#opt_image_preview").attr("src") || "") + '" style="max-width:60px;max-height:60px;">')) : (d = parseFloat(d, 10).toFixed(2), $(o).find("." + c).append(d).find("input").first().val(parseFloat(d)).prop('disabled', false)), $(l[i]).val("")
        }
        $(document).on("click", "a.remove", function (e) {
            e.preventDefault();
            inlineRemove(this);
        }), $(o).removeAttr("id"), $("#opt_mid :selected").prop('selected', false), $("#opt_mid:first-child").prop("selected", true), $(e).append($(o)), options_added++
    }
    return !1
}

function ajaxSelected(t, e, i) {
    var a = ADMIN_FILE;
    switch ($("#result_" + e).val(t.id), i.toLowerCase()) {
        case "user":
            $.getJSON("./" + a, {
                _g: "xml",
                type: "address",
                q: t.id,
                function: "search"
            }, function(t) {
                $("select.address-list>option.temporary").remove();
                for (var e = 0; e < t.length; e++) {
                    var i = document.createElement("option");
                    $(i).val(e), $(i).html(t[e].description), $(i).addClass("temporary"), $(".address-list").append(i)
                }
                addresses = t
            });
            break;
        case "product":
            $("#add-price").val(t.data.price), $("#add-subtotal").html(($("#add-quantity").val() * t.data.price).toFixed(2)), data = t.data
    }
    for (key in t.data) "" != t.data[key] && $("#ajax_" + key).val(t.data[key]).trigger("change");
    $("#result_" + e).hasClass("clickSubmit") && $("#result_" + e).closest("form").trigger("submit")
}

function ajaxSuggest(t, e, i) {
    var a = "./" + ADMIN_FILE,
        n = {
            _g: "xml",
            type: i,
            q: t,
            function: "search"
        };
    $.get(a, n, function(t) {
        for (var i = [], a = 0; a < t.length; a++) i.push({
            id: t[a].value,
            value: t[a].display,
            info: t[a].info,
            data: t[a].data
        });
        e(i)
    }, "json")
}

function ajaxElasticSearch(page) {
  const admin = ADMIN_FILE;
  $.getJSON(`./${admin}`, {_g:"xml", page, "function":"rebuildElasticsearch"}, (res) => {
    const redirect = '?_g=maintenance&_=' + Math.floor(Date.now()/1000) + '#elasticsearch';
    if (res?.error === 'true') { window.location.href = redirect; return; }

    if (res.es_count && res.es_size) {
      $("#es_count").text(Number(res.es_count).toLocaleString());
      $("#es_size").text(res.es_size);
    }
    $("#progress_bar").css({ width: res.percent + "%" });
    $("#progress_bar_percent").text(Math.round(res.percent) + "%");

    if (res.percent === 100 || res.complete === "true") {
      window.onbeforeunload = null;
      setTimeout(() => { window.location.href = redirect; }, 2000);
    } else {
      setTimeout(() => ajaxElasticSearch(page + 1), 0);
    }
  });
}

// Thin shim: legacy callers still trigger this; delegate to the Layer 2
// recalculator on the enclosing [data-cc-row-list][data-cc-recalc] table.
// The actual logic lives in window.ccRecalc.orderBuilder below.
function updateOrderTotals(t) {
    var $list = (t && t.length) ? t.closest("[data-cc-row-list][data-cc-recalc]") : $();
    if (!$list.length) { $list = $("[data-cc-row-list][data-cc-recalc='orderBuilder']"); }
    if ($list.length && window.ccRowList) { window.ccRowList.recalc($list); }
}

// Order-builder recalculator. Reads canonical state from data-cc-field inputs
// and writes computed line, subtotal, total_tax, total back via the Layer 2
// summary/rows mechanism. Replaces the old inline-mutating updateOrderTotals
// that suffered from $(this) === window, stale totals on tax-add, and toFixed
// precision drift.
window.ccRecalc = window.ccRecalc || {};
window.ccRecalc.orderBuilder = function (ctx) {
    var rows = ctx.rows, summary = ctx.summary || {};
    var toMoney = function (v) { v = +v; if (!isFinite(v)) v = 0; return Math.round(v * 100) / 100; };
    var fmt = function (v) { return toMoney(v).toFixed(2); };

    var rowResults = [];
    var subtotalRaw = 0;
    var totalTaxRaw = 0;

    rows.forEach(function (row) {
        if (row.kind === 'line') {
            var qty = +row.qty || 0;
            var price = +row.price || 0;
            var line = toMoney(qty * price);
            subtotalRaw += line;
            // Echo only the computed line back; leave qty/price as user typed.
            rowResults.push({ line: fmt(line) });
        } else if (row.kind === 'staging') {
            // Inline-add row: compute its own qty * price preview but don't
            // contribute to the order subtotal — staging values are only
            // committed when the user clicks +.
            var sQty = +row.qty || 0;
            var sPrice = +row.price || 0;
            rowResults.push({ line: fmt(toMoney(sQty * sPrice)) });
        } else if (row.kind === 'tax') {
            totalTaxRaw += +row.amount || 0;
            rowResults.push({});
        } else {
            rowResults.push(null);
        }
    });

    var subtotal = toMoney(subtotalRaw);
    var totalTax = toMoney(totalTaxRaw);

    var discountInput = +summary.discount || 0;
    var discountValue = discountInput;
    var summaryOut = {
        subtotal: fmt(subtotal),
        total_tax: fmt(totalTax)
    };

    if (summary.discount_type === 'p') {
        if (discountInput > 100) {
            discountInput = 100;
            summaryOut.discount = '100';
        }
        discountValue = toMoney(subtotal * discountInput / 100);
    }

    var shipping = +summary.shipping || 0;
    var credit = +summary.credit_used || 0;
    var total = toMoney(subtotal - discountValue + shipping + totalTax - credit);
    summaryOut.total = fmt(total);

    return {
        rows: rowResults,
        summary: summaryOut,
        totals: {
            '#discount_percent': summary.discount_type === 'p' ? '%' : ''
        }
    };
};

function productOptionPrices(id) {
  const $price = $("#" + id + "_price");
  let base = +$price.attr("original");
  $("span[rel="+id+"] select").each(function () {
    const rel = $(this).find("option:selected").attr("rel");
    if (!rel) return;
    const sign = rel[0], val = +rel.slice(1);
    if (val > 0) base = sign === '+' ? base + val : sign === '-' ? base - val : +rel; // fallback
  });
  $("span[rel="+id+"] input, span[rel="+id+"] textarea").each(function () {
    const v = $(this).val();
    const rel = $(this).attr("rel");
    if (!v || !rel) return;
    const sign = rel[0], val = +rel.slice(1);
    if (val > 0) base = sign === '+' ? base + val : sign === '-' ? base - val : +rel;
  });
  $price.val(base.toFixed(2));
  $(".update-subtotal input.number").trigger("change");
  return false;
}
function fmSearch(mode, term, token) {
    if(term.length==0) return false;
    var requestData = {};
    requestData['mode'] = mode;
    requestData['term'] = term;
    requestData['token'] = token;
    $.ajax({
       type: 'post',
       url: "?_g=xml&function=fmSearch",
       data: requestData,
       dataType: "text",
       success: function(responseData) {
          // Strip the AJAX endpoint's modal wrapper (kept for backward compat
          // with any caller still using colorbox) and render inline above the
          // file grid. Hide the normal listing while results are displayed.
          var $grid = $('#fm-wrapper');
          var $bulk = $('.form_control.fm-bulk-actions');
          $('#fm-search-results').remove();
          $grid.hide();
          $bulk.hide();
          var inner = $(responseData);
          if (inner.hasClass('mail_modal')) inner = inner.children();
          var $box = $('<div id="fm-search-results" class="fm-search-results"></div>');
          $box.append('<div class="fm-search-results__head"><a href="#" class="button tiny fm-search-clear"><i class="fa fa-arrow-left" aria-hidden="true"></i> Back to all files</a></div>');
          $box.append(inner);
          $box.insertBefore($grid);
       }
    });
}
$(document).on('click', '.fm-search-clear', function(e) {
    e.preventDefault();
    $('#fm-search-results').remove();
    $('#fm-wrapper').show();
    $('.form_control.fm-bulk-actions').show();
    $('#fm-search-term').val('').trigger('focus');
});

// Sent without the "#": ModSecurity rules for Drupal block values such as "#Options"
function ccSetPreviousTab(tab) {
    $('#previous-tab, input.previous-tab').val(String(tab).replace(/^#/, ''));
}

/* For action tabs registered with a `[#tab => url]` map (data-action-map),
   swap the rendered href to match the currently active tab. Called on page-load
   tab init and on tab click. Hides the tab on anchors with no entry — e.g. a
   "Clear log" tab is hidden when the active sub-tab has nothing to clear. */
function ccSyncActionTabs(activeAnchor) {
    if (!activeAnchor) return;
    $('#tab_control .tab--action[data-action-map]').each(function() {
        var raw = $(this).attr('data-action-map');
        if (!raw) return;
        var map;
        try { map = JSON.parse(raw); } catch (e) { return; }
        if (!map) return;
        // Match either "#anchor" or "anchor" key forms.
        var url = map[activeAnchor] || map[activeAnchor.replace(/^#/, '')];
        if (url) {
            $(this).children('a').attr('href', url);
            $(this).show();
        } else {
            $(this).hide();
        }
    });
}

/* When the tab row wraps, move the active tab to the end of #tab_control so it
   lands on the last (bottom) row, keeping its visual merge with the page below. */
function ccRepositionActiveTab() {
    var $tc = $('#tab_control');
    if (!$tc.length) return;
    var $tabs = $tc.find('.tab');
    if ($tabs.length < 2) return;
    if (!$tc.data('ccOrigOrderSet')) {
        $tabs.each(function(i) { $(this).attr('data-cc-order', i); });
        $tc.data('ccOrigOrderSet', true);
    }
    var sorted = $tc.find('.tab').get().sort(function(a, b) {
        return parseInt(a.getAttribute('data-cc-order'), 10) - parseInt(b.getAttribute('data-cc-order'), 10);
    });
    $.each(sorted, function() { $tc.append(this); });
    var $refreshed = $tc.find('.tab');
    var $selected = $refreshed.filter('.tab-selected').first();
    if (!$selected.length) return;
    // With flex-wrap: wrap-reverse the first flex line sits at the bottom.
    // Determine the bottom row's top-offset (max of all tabs' offsetTop).
    var maxTop = 0;
    $refreshed.each(function() {
        var t = this.offsetTop;
        if (t > maxTop) maxTop = t;
    });
    var minTop = Number.MAX_SAFE_INTEGER;
    $refreshed.each(function() {
        var t = this.offsetTop;
        if (t < minTop) minTop = t;
    });
    $refreshed.removeClass('tab-overflow');
    if (maxTop === minTop) return; // not wrapped
    // If selected not on the bottom (max offsetTop) row, move it to the start
    // so it lands on the first flex line (the bottom row under wrap-reverse).
    if ($selected[0].offsetTop !== maxTop) {
        $tc.prepend($selected);
    }
    // Re-query after potential reorder, then mark any tab not on the bottom row
    // as an overflow tab so CSS can de-emphasise it.
    $tc.find('.tab').each(function() {
        if (this.offsetTop !== maxTop) $(this).addClass('tab-overflow');
    });
}
$(document).ready(ccRepositionActiveTab);
$(window).on('load resize', ccRepositionActiveTab);
$(document).on('click', '#tab_control .tab', function() { setTimeout(ccRepositionActiveTab, 0); });


/* Number fields carry min and max, but a browser only enforces them when the form
   is validated, so 300 typed into a field capped at 100 sat there looking accepted
   and was saved. Pull the value back into range when the field loses focus.
   Delegated, so it covers fields added to the page after load. */
$(document).on('blur', 'input[type="number"]', function() {
    var raw = String(this.value).trim();
    if (raw === '') return;
    var n = parseFloat(raw);
    if (isNaN(n)) return;
    var max = this.getAttribute('max'), min = this.getAttribute('min');
    if (max !== null && max !== '' && n > parseFloat(max)) n = parseFloat(max);
    if (min !== null && min !== '' && n < parseFloat(min)) n = parseFloat(min);
    if (String(n) !== raw) {
        this.value = n;
        $(this).trigger('change');
    }
});


/* Product > Categories tab: client-side filter and selected-row highlighting.
   See cubecart/v6#4209 — the list is one row per category (hundreds on some
   stores), and a small ticked checkbox is easy to miss in a long list, so
   make selections obvious and let the list be narrowed by name.
   Rows are hidden, never removed, so the checkboxes of filtered-out categories
   still submit and no assignment is lost on save. */
function ccCategoryPickerInit() {
    var $table = $('#cat_table');
    if (!$table.length) return;

    var $rows = $table.find('tbody tr.cat-row'),
        $input = $('#cat_filter_input'),
        $selectedOnly = $('#cat_filter_selected'),
        $noMatch = $('#cat_no_match'),
        $count = $('#cat_filter_count'),
        countLang = $count.data('lang') || '%1$s';

    // Cache the lowercased path once — filtering runs on every keystroke.
    $rows.each(function() {
        this.ccCatName = $(this).find('.cat-name').text().toLowerCase();
    });

    // Highlight and count. Deliberately does not touch visibility: unticking a
    // row while "selected only" is on must not make it vanish under the cursor.
    function refreshState() {
        var checked = 0;
        $rows.each(function() {
            var $row = $(this),
                on = $row.find('input.check_cat').prop('checked');
            if (on) checked++;
            $row.toggleClass('is-checked', !!on)
                .toggleClass('is-primary', $row.find('input.check-primary').prop('checked'));
        });
        $count.text(countLang.replace('%1$s', checked));
    }

    // Reads is-checked, so refreshState() must have run first.
    function refreshVisibility() {
        var term = String($input.val() || '').trim().toLowerCase(),
            selectedOnly = $selectedOnly.prop('checked'),
            shown = 0;
        $rows.each(function() {
            var $row = $(this),
                visible = (!selectedOnly || $row.hasClass('is-checked')) &&
                          (!term || this.ccCatName.indexOf(term) !== -1);
            $row.toggleClass('is-hidden', !visible);
            if (visible) shown++;
        });
        $noMatch.toggleClass('is-hidden', shown !== 0);
    }

    // Check/uncheck all applies to the rows currently in view only — with a
    // filter active, silently clearing categories the admin cannot see would be
    // a trap. Hence its own handler rather than the generic .check-all one.
    $('#cat_check_all').on('change', function() {
        var on = this.checked;
        $rows.not('.is-hidden').find('input.check_cat').prop('checked', on);
        refreshState();
    });

    $input.on('input search', refreshVisibility);
    $selectedOnly.on('change', refreshVisibility);
    // Deferred: the .check-primary handler ticks its own checkbox on click
    // without firing change, so read the state after it has run.
    $table.on('change click', 'input.check_cat, input.check-primary', function() {
        setTimeout(refreshState, 0);
    });

    refreshState();
    refreshVisibility();
}
$(document).ready(ccCategoryPickerInit);

/* On/off settings (cubecart/v6#4735). Each one is <input type="hidden" class="toggle">
   holding 0 or 1, and that hidden input stays the value the form posts, so templates
   and extensions need no change. Next to it goes a native checkbox drawn as a switch.
   The switch has no name, so it never posts; it works with the mouse, the keyboard
   and screen readers, and the row's <label for> is pointed at it. Lookups go by DOM
   position (the switch always follows its hidden input), so cloned rows keep working. */
function ccEscapeId(id) {
    return (window.CSS && CSS.escape) ? CSS.escape(id) : String(id).replace(/(["\\])/g, '\\$1');
}
function ccInitToggles(context) {
    $(context).find('input.toggle[type="hidden"]').addBack('input.toggle[type="hidden"]').each(function() {
        var next = this.nextElementSibling;
        if (next && next.classList.contains('cc-switch')) {
            // Already has one (a cloned row): match it to the hidden input, which
            // may have been changed while the row was not yet in the page.
            next.checked = this.value == '1';
            next.disabled = this.disabled;
            return;
        }
        var sw = document.createElement('input');
        sw.type = 'checkbox';
        sw.className = 'cc-switch';
        sw.setAttribute('role', 'switch');
        sw.checked = this.value == '1';
        sw.disabled = this.disabled;
        var style = this.getAttribute('style');
        if (style) sw.setAttribute('style', style);
        if (this.id) {
            sw.id = this.id + '_switch';
            var labels = document.querySelectorAll('label[for="' + ccEscapeId(this.id) + '"]');
            for (var i = 0; i < labels.length; i++) {
                labels[i].htmlFor = sw.id;
            }
        }
        this.parentNode.insertBefore(sw, this.nextSibling);
    });
}
// Toggles added after page load (AJAX content, cloned rows) get a switch too.
function ccWatchToggles() {
    if (!window.MutationObserver || !document.body) return;
    var sel = 'input.toggle[type="hidden"]';
    new MutationObserver(function(mutations) {
        for (var i = 0; i < mutations.length; i++) {
            var added = mutations[i].addedNodes;
            for (var j = 0; j < added.length; j++) {
                var n = added[j];
                if (n.nodeType === 1 && (n.matches(sel) || n.querySelector(sel))) {
                    ccInitToggles(n);
                }
            }
        }
    }).observe(document.body, {childList: true, subtree: true});
}
$(document).on('change', 'input.cc-switch', function() {
    var hidden = this.previousElementSibling;
    if (hidden && $(hidden).is('input.toggle')) {
        $(hidden).val(this.checked ? '1' : '0').trigger('change');
    }
});
// Code that sets a toggle should call .val(x).trigger('change'); this keeps the switch in step.
$(document).on('change', 'input.toggle[type="hidden"]', function() {
    var sw = this.nextElementSibling;
    if (sw && sw.classList.contains('cc-switch')) {
        sw.checked = this.value == '1';
        sw.disabled = this.disabled;
    }
});

/* DEPRECATED compatibility shim (cubecart/v6#4734). Remove in the next major release.
   Admin checkboxes used to be invisible and drawn as an image on a
   <div class="custom-checkbox"> wrapper, ticked by a "selected" class. They are native
   now and core no longer uses the wrapper. It is still added, with no visual effect
   (display: contents), only so extension code that selects ".custom-checkbox input"
   or reads the "selected" class keeps working. Do not rely on it in new code. */
function ccLegacyCheckboxWrap() {
    $('input[type="checkbox"]').not('.cc-switch').each(function() {
        if (!$(this).parent().hasClass('custom-checkbox')) {
            $(this).wrap('<div class="custom-checkbox"></div>');
        }
        $(this).parent().toggleClass('selected', this.checked);
    });
}
function ccLegacyCheckboxSync() {
    $('.custom-checkbox > input[type="checkbox"]').each(function() {
        $(this).parent().toggleClass('selected', this.checked);
    });
}
$(document).on('change', '.custom-checkbox > input[type="checkbox"]', function() {
    $(this).parent().toggleClass('selected', this.checked);
});
// "Check all" and similar controls tick boxes without firing change.
$(document).on('click', '.check-all, .check-primary, .check_cat', ccLegacyCheckboxSync);

/* Forms that post less (cubecart/v6#4736). PHP silently drops every field after
   max_input_vars, the security token (always last) goes with them, and the whole
   save is thrown away.

   A .reorder-list with data-order-field="name" posts its order as one field of
   comma-separated row IDs (each row's data-id), written only when it is dragged,
   instead of a hidden field in every row. */
function ccWriteOrder(list) {
    var field = list.getAttribute('data-order-field');
    var form = $(list).closest('form').get(0);
    if (!field || !form) return;
    var ids = $(list).children('[data-id]').map(function() {
        return this.getAttribute('data-id');
    }).get().join(',');
    var input = $(form).find('input[type="hidden"]').filter(function() {
        return this.name === field;
    }).get(0);
    if (!input) {
        input = document.createElement('input');
        input.type = 'hidden';
        input.name = field;
        form.appendChild(input);
    }
    input.value = ids;
}
// jQuery UI 1.12.1 sortable adds its handle class one row at a time, and every call
// re-sorts all the handles so far, so a list of 1,000 option values took seconds to
// set up and 5,000 took minutes. Same result, added to every handle in one call.
if ($.widget && $.ui && $.ui.sortable) {
    $.widget('ui.sortable', $.ui.sortable, {
        _setHandleClassName: function() {
            var handles = [];
            this._removeClass(this.element.find('.ui-sortable-handle'), 'ui-sortable-handle');
            $.each(this.items, function() {
                var handle = this.instance.options.handle;
                handles.push.apply(handles, (handle ? this.item.find(handle) : this.item).get());
            });
            this._addClass($(handles), 'ui-sortable-handle');
        }
    });
}
// In a multi-select list, clicking a group's name selects all of its values, and
// clicking it again when they are all selected clears them. Other groups keep
// their selection (Product Options > Option Sets: add values to a set).
$(document).on('mousedown', 'select[multiple] optgroup', function(e) {
    if (e.target !== this) return;
    e.preventDefault();
    var $options = $(this).children('option:not(:disabled)');
    var all = $options.length > 0 && $options.filter(':selected').length === $options.length;
    $options.prop('selected', !all);
    $(this).closest('select').trigger('change').trigger('focus');
});
// Runs after the form's other submit handlers, and only if none of them stopped it.
$(document).on('submit', 'form', function(e) {
    if (e.isDefaultPrevented() || (this.method || '').toLowerCase() !== 'post') return;
    // <input class="post-if-changed" data-original="..."> (or a <select>) posts only when its value changed.
    var held = $(this).find('input.post-if-changed, select.post-if-changed').filter(function() {
        return !this.disabled && this.value === this.getAttribute('data-original');
    }).prop('disabled', true);
    var limit = parseInt($('#val_max_input_vars').text(), 10);
    if (!limit || !window.FormData) return;
    var count = 0;
    new FormData(this).forEach(function() { count++; });
    var submitter = e.originalEvent && e.originalEvent.submitter;
    if (submitter && submitter.name) count++;
    if (count > limit) {
        e.preventDefault();
        held.prop('disabled', false);
        var msg = $('#val_lang_max_input_vars').text();
        alert(msg.replace('%s', limit) + ' (' + count + ')');
    }
});
// Coming back to a page from the browser's back/forward cache must not leave fields disabled.
$(window).on('pageshow', function(e) {
    if (e.originalEvent && e.originalEvent.persisted) {
        $('input.post-if-changed:disabled, select.post-if-changed:disabled').prop('disabled', false);
    }
});

/* Code is edited in a code box (#4742, #4743):
     <textarea class="cc-code" data-cc-mode="smarty|html|php" data-cc-height="600">
   A whole HTML document (the invoice template, the page a closed store shows) cannot be
   put back as it was by a visual editor, and PHP (a code snippet, a hook file) is not
   something to edit in one. Every such box is set up here, once, so that they all look
   and behave the same and all follow the light or dark colour scheme.

   Options, on the textarea:
     data-cc-mode="php"       what the code is: smarty (the default), html or php
     data-cc-height="600"     the height of the editor, in pixels
     data-cc-source="#id"     an input that holds the code base64-encoded: the box starts with it, decoded
     data-cc-target="#id"     an input kept up to date with the code, base64-encoded (it may be the same one)
     readonly                 to be read, not typed in

   For other scripts: ccCode.get(textarea), ccCode.set(textarea, code).

   Ace is loaded by main.php on a page that has such a box; without it the text box is the editor. */
window.ccCode = {
    /** The code in a code box */
    get: function(textarea) {
        return $(textarea).val();
    },
    /** Replace the code in a code box */
    set: function(textarea, code) {
        var editor = $(textarea).data('ccCodeEditor');
        if (editor) {
            editor.setValue(code, -1); // which fills the text box, and whatever is kept in step with it
        } else {
            $(textarea).val(code).trigger('change');
        }
    }
};
$(function() {
    var dark = window.ccTheme ? window.ccTheme.query : (window.matchMedia ? window.matchMedia('(prefers-color-scheme: dark)') : null);
    var editors = [];
    var theme = function() {
        return (dark && dark.matches) ? 'ace/theme/tomorrow_night' : 'ace/theme/github';
    };
    $('textarea.cc-code').each(function() {
        var $source = $(this), mode = $source.attr('data-cc-mode');
        var $from = $source.attr('data-cc-source') ? $($source.attr('data-cc-source')) : $();
        var $to = $source.attr('data-cc-target') ? $($source.attr('data-cc-target')) : $();
        if ($from.length) {
            try {
                $source.val(b64DecodeUnicode($from.val()));
            } catch (e) { /* not base64: the box starts empty */ }
            // This is what the box starts with, not a change someone made
            this.defaultValue = $source.val();
            $source.data('dirtyInitialValue', $source.val());
        }
        if ($to.length) {
            $source.on('input change', function() {
                $to.val(b64EncodeUnicode($source.val()));
            });
        }
        if (!window.ace) return;
        var holder = document.createElement('div');
        holder.className = 'cc-code-editor';
        holder.style.height = (parseInt($source.attr('data-cc-height'), 10) || 450) + 'px';
        $source.after(holder);
        var editor = ace.edit(holder);
        editor.session.setUseWrapMode(true);
        editor.setOptions({
            highlightActiveLine: true,
            showPrintMargin: false,
            theme: theme(),
            mode: 'ace/mode/' + ((mode === 'html' || mode === 'php') ? mode : 'smarty')
        });
        // PHP is checked as it is typed. A template is not: the HTML checker would call its tags mistakes.
        editor.session.setUseWorker(mode === 'php');
        editor.setReadOnly($source.prop('readOnly'));
        editor.setValue($source.val(), -1);
        editor.getSession().on('change', function() {
            $source.val(editor.getSession().getValue()).trigger('change');
        });
        if ($source.attr('aria-label')) {
            editor.textInput.getElement().setAttribute('aria-label', $source.attr('aria-label'));
        }
        $source.hide().data('ccCodeEditor', editor);
        editors.push(editor);
    });
    if (!editors.length) return;
    if (dark && dark.addEventListener) {
        dark.addEventListener('change', function() {
            editors.forEach(function(editor) {
                editor.setTheme(theme());
            });
        });
    }
    // One on a tab that was not showing has no size until its tab is opened
    $(document).on('click', 'div.tab', function() {
        window.setTimeout(function() {
            editors.forEach(function(editor) {
                editor.resize();
            });
        }, 0);
    });
});

/* Narrow and touch screens (#4765). The layout is in styles/responsive.css; this is what CSS
   cannot do. A wide screen is left as it was, with one exception: a table too wide for its
   column now scrolls in a box of its own, where it used to push the whole page sideways. */
(function ($) {
    var narrow = window.matchMedia ? window.matchMedia('(max-width: 900px)') : null;
    var isNarrow = function () { return !!(narrow && narrow.matches); };
    var $body = $(document.body);

    /* The sidebar as a slide-in menu */
    function searchPanel(open) {
        var $panel = $('#sidebar_contain');
        if ($panel.length && !open && parseInt($panel.css('left'), 10) > -340) {
            $panel.stop(true).animate({ left: '-340px' });
        }
    }
    function menu(open) {
        $body.toggleClass('nav-open', !!open);
        $('#nav_toggle').attr('aria-expanded', open ? 'true' : 'false');
        if (!open) searchPanel(false);
    }
    $(document).on('click', '#nav_toggle', function () {
        menu(!$body.hasClass('nav-open'));
    }).on('click', '#nav_overlay', function () {
        menu(false);
    }).on('keyup', function (e) {
        if (e.key === 'Escape' && $body.hasClass('nav-open')) menu(false);
    }).on('click', function (e) {
        // The search panel shuts when the mouse leaves it. A finger never leaves, so a tap elsewhere shuts it
        if (isNarrow() && !$(e.target).closest('#sidebar_contain, #search-placeholder, .jqac-menu').length) searchPanel(false);
    });

    /* The quick links (store status, help) sit in the breadcrumb bar on a wide screen and at the
       foot of the menu on a narrow one, where the bar has no room for them */
    function placeQuickLinks() {
        var $links = $('ul.quick_links').first(), $bar = $('#breadcrumbs .inner');
        if (!$links.length || !$bar.length) return;
        if (isNarrow()) {
            if (!$links.parent().is('#navigation')) $links.appendTo('#navigation');
        } else if (!$links.parent().is($bar)) {
            $links.prependTo($bar);
        }
    }

    /* Tabs are one strip on a narrow screen: the selected one is kept in view */
    function showSelectedTab() {
        var strip = document.getElementById('tab_control');
        var tab = strip ? strip.querySelector('.tab-selected') : null;
        if (!tab || !isNarrow()) return;
        strip.scrollLeft = Math.max(0, tab.offsetLeft - (strip.clientWidth - tab.offsetWidth) / 2);
    }

    /* A table wider than the column it is in scrolls sideways in a box of its own. On a screen
       between a phone's and a desktop's, a list that can read as rows (class="cc-rows") does that
       instead: on a phone it always does, and there the stylesheet needs no telling */
    var between = window.matchMedia ? window.matchMedia('(min-width: 701px) and (max-width: 900px)') : null;
    /* The columns a phone leaves out (r-hide) are the first to go on such a screen: the table may fit
       without them. Their headings are marked to go with them. Only where every row leaves out the
       same columns, so that the rest still line up */
    function trimmable(table) {
        var head = table.tHead && table.tHead.rows[table.tHead.rows.length - 1], rows = table.tBodies[0] ? table.tBodies[0].rows : [];
        var hide = null, same = !!head && rows.length > 0;
        $(rows).each(function () {
            var mine = '', col = 0, spans = false;
            $(this).children().each(function () {
                if ((this.colSpan || 1) > 1) spans = true;
                if (this.classList.contains('r-hide')) mine += col + ',';
                col += this.colSpan || 1;
            });
            if (spans) return;
            if (hide === null) hide = mine;
            else if (hide !== mine) same = false;
        });
        if (!same || !hide) return false;
        var col = 0;
        $(head).children().each(function () {
            if ((',' + hide).indexOf(',' + col + ',') !== -1) this.classList.add('r-hide');
            col += this.colSpan || 1;
        });
        return true;
    }
    function fitTables() {
        var tablet = !!(between && between.matches);
        $('#page_content table').each(function () {
            var box = this.parentNode;
            // A box a few pixels wide is no column of the page (a chart keeps a hidden table of its figures)
            if (!box || !this.getClientRects().length || box.clientWidth < 10) return;
            if (tablet && this.classList.contains('cc-rows')) {
                if (this.classList.contains('cc-squeezed') || this.offsetWidth <= box.clientWidth + 1) return;
                if (!this.classList.contains('cc-trimmed') && trimmable(this)) {
                    this.classList.add('cc-trimmed');
                    if (this.offsetWidth <= box.clientWidth + 1) return;
                }
                this.classList.add('cc-squeezed');
                if ($(this).data('ccSortStrip')) $(this).data('ccSortStrip').addClass('cc-shown');
                return;
            }
            if ($(box).hasClass('cc-scroll-x')) return;
            if (this.offsetWidth > box.clientWidth + 1) $(this).wrap('<div class="cc-scroll-x"></div>');
        });
    }
    /* The screen is another width: each list is a whole table again until it is seen not to fit */
    var lastWidth = window.innerWidth;
    function unsqueeze() {
        if (window.innerWidth === lastWidth) return;
        lastWidth = window.innerWidth;
        $('table.cc-squeezed, table.cc-trimmed').removeClass('cc-squeezed cc-trimmed');
        $('.cc-sort.cc-shown').removeClass('cc-shown');
    }

    /* A list that reads as rows on a phone (class="cc-rows", see responsive.css) */
    function tidyRows() {
        // A cell marked r-label is named by the heading of its column
        $('table.cc-rows').each(function () {
            var table = this, heads = null;
            $(table).find('> tbody > tr > .r-label:not([data-label]), > tfoot > tr > .r-label:not([data-label])').each(function () {
                if (!heads) {
                    heads = [];
                    $(table).find('> thead > tr').last().children().each(function () {
                        var text = $.trim($(this).text()).replace(/\s+/g, ' ').replace(/\s*\*$/, '');
                        for (var n = this.colSpan || 1; n > 0; n--) heads.push(text);
                    });
                }
                var col = 0;
                for (var cell = this.previousElementSibling; cell; cell = cell.previousElementSibling) col += cell.colSpan || 1;
                if (heads[col]) this.setAttribute('data-label', heads[col]);
            });
        });
        // A detail with nothing in it is left out. A dot follows each detail that has another after
        // it on its line: not the last one, and not one whose next detail starts a line of its own
        $('table.cc-rows > tbody > tr').each(function () {
            var shown = [];
            $(this).children('td.r-meta, td.r-text').each(function () {
                var blank = !this.firstElementChild && !/\S/.test(this.textContent.replace(/\u00a0/g, ' '));
                if (blank !== this.classList.contains('r-blank')) this.classList.toggle('r-blank', blank);
                if (!blank && this.classList.contains('r-meta') && !this.classList.contains('r-hide')) shown.push(this);
            });
            for (var i = 0; i < shown.length; i++) {
                var end = i === shown.length - 1 || shown[i + 1].classList.contains('r-line');
                if (end !== shown[i].classList.contains('r-end')) shown[i].classList.toggle('r-end', end);
            }
        });
        // Its column headings are not shown on a phone, so what it can be sorted by is offered as a
        // strip of buttons above it, made from the headings' own links
        $('table.cc-rows').each(function () {
            var $table = $(this);
            if ($table.data('ccSort')) return;
            $table.data('ccSort', true);
            var $links = $table.children('thead').find('a[href]').filter(function () {
                return $(this).find('i.fa-sort, i.fa-sort-asc, i.fa-sort-desc').length > 0;
            });
            if (!$links.length) return;
            var $strip = $('<div class="cc-sort"><i class="fa fa-sort-amount-asc" aria-hidden="true"></i></div>');
            $links.each(function () {
                var $icon = $(this).find('i.fa').first();
                var $chip = $('<a></a>').attr('href', this.getAttribute('href')).attr('title', $icon.attr('title') || '').text($.trim($(this).text()));
                if (!$icon.hasClass('fa-sort')) $chip.addClass('cc-sort--on').append($icon.clone().removeAttr('title').attr('aria-hidden', 'true'));
                $strip.append($chip);
            });
            $strip.insertBefore($table);
            $table.data('ccSortStrip', $strip);
            if ($table.hasClass('cc-squeezed')) $strip.addClass('cc-shown');
        });
        // The one in use is in view (the strip has no size until its tab is open, on a phone)
        $('.cc-sort').each(function () {
            var on = this.querySelector('.cc-sort--on');
            if (!on || !this.clientWidth || this.getAttribute('data-shown')) return;
            this.setAttribute('data-shown', '1');
            if (on.offsetLeft + on.offsetWidth > this.clientWidth) this.scrollLeft = Math.max(0, on.offsetLeft - 40);
        });
    }

    /* A tick box at the start of such a row: the cell round it takes the tap */
    var phone = window.matchMedia ? window.matchMedia('(max-width: 700px)') : null;
    $(document).on('click', 'table.cc-rows > tbody > tr > td.r-check', function (e) {
        if (e.target !== this || !phone || !(phone.matches || $(this).closest('table').hasClass('cc-squeezed'))) return;
        var box = this.querySelector('input[type="checkbox"], input[type="radio"]');
        if (box && !box.disabled) box.click();
    });

    var settle;
    function arrange() {
        placeQuickLinks();
        tidyRows();
        fitTables();
        showSelectedTab();
    }
    $(arrange);
    $(window).on('load', arrange).on('resize orientationchange', function () {
        window.clearTimeout(settle);
        settle = window.setTimeout(function () {
            if (!isNarrow()) menu(false);
            unsqueeze();
            arrange();
        }, 120);
    });
    // A tab that was not showing has no size until it is opened. Bound to the tabs themselves:
    // their own handler stops the click before it reaches the document
    $(function () {
        $('#tab_control .tab').on('click', function () {
            window.setTimeout(function () {
                fitTables();
                showSelectedTab();
            }, 30);
        });
        // Whatever else changes the size of the page (a section opened, rows added)
        var content = document.getElementById('page_content');
        if (content && window.ResizeObserver) {
            var due = 0;
            new ResizeObserver(function () {
                window.clearTimeout(due);
                due = window.setTimeout(function () {
                    tidyRows();
                    fitTables();
                }, 60);
            }).observe(content);
        }
    });

    /* Rows are put in order by dragging, and jQuery UI's sortable follows a mouse. A finger is
       passed on to it as one: at once on a row's handle, after a short hold on a whole tile */
    var drag = null;
    function pass(type, touch, target) {
        target.dispatchEvent(new MouseEvent(type, {
            bubbles: true, cancelable: true, view: window, button: 0, buttons: type === 'mouseup' ? 0 : 1,
            clientX: touch.clientX, clientY: touch.clientY, screenX: touch.screenX, screenY: touch.screenY
        }));
    }
    function pickUp() {
        if (!drag || drag.on) return;
        drag.on = true;
        pass('mousedown', drag.start, drag.target);
    }
    if (window.MouseEvent && document.addEventListener) {
        document.addEventListener('touchstart', function (e) {
            if (e.touches.length !== 1 || !e.target.closest) return;
            var handle = e.target.closest('.reorder-list a.handle');
            var tile = handle ? null : e.target.closest('.ui-sortable > li');
            if ((!handle && !tile) || e.target.closest('a:not(.handle), button, input, select')) return;
            drag = { on: false, start: e.touches[0], target: e.target, timer: 0 };
            if (handle) {
                pickUp();
                e.preventDefault();
            } else {
                drag.timer = window.setTimeout(pickUp, 350);
            }
        }, { passive: false });
        document.addEventListener('touchmove', function (e) {
            if (!drag) return;
            var t = e.touches[0];
            if (!drag.on) {
                // The finger moved before the hold was up: it is scrolling the page
                if (Math.abs(t.clientX - drag.start.clientX) + Math.abs(t.clientY - drag.start.clientY) > 10) {
                    window.clearTimeout(drag.timer);
                    drag = null;
                }
                return;
            }
            e.preventDefault();
            pass('mousemove', t, document);
        }, { passive: false });
        var drop = function (e) {
            if (!drag) return;
            window.clearTimeout(drag.timer);
            if (drag.on) {
                pass('mouseup', e.changedTouches[0], document);
                e.preventDefault();
            }
            drag = null;
        };
        document.addEventListener('touchend', drop, { passive: false });
        document.addEventListener('touchcancel', drop, { passive: false });
    }
})(jQuery);
