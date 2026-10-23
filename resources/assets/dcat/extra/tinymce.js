// Dcat's lifecycle adapter; TinyMCE itself is distributed separately under GPLv2+.
(function (Dcat, $, tinymce) {
    Dcat.initTinyMCE = function (element, options) {
        if (!element || !element.isConnected) return Promise.resolve([]);
        var previous = tinymce.get(element.id);
        if (previous) previous.remove();

        var opts = $.extend({}, options), setup = opts.setup, initialized = opts.init_instance_callback;
        opts.target = element;
        delete opts.selector;
        opts.setup = function (editor) {
            var $form = $(element).closest('form');
            var sync = function () {
                if (editor.initialized && !editor.removed) editor.save();
            };
            var beforeReplace = function (event) {
                var container = event.target;
                if (container === document || container === element || $.contains(container, element)) editor.remove();
            };
            // ajaxSubmit serializes before Dcat's beforeSubmit callback runs.
            $form.on('form-pre-serialize', sync);
            $(document).on('pjax:beforeReplace', beforeReplace);
            editor.on('input change undo redo SetContent', sync);
            editor.on('remove', function () {
                $form.off('form-pre-serialize', sync);
                $(document).off('pjax:beforeReplace', beforeReplace);
            });
            if (typeof setup === 'function') setup.apply(this, arguments);
        };
        opts.init_instance_callback = function (editor) {
            // A navigation can finish before TinyMCE's asynchronous initialization.
            if (!element.isConnected) { editor.remove(); return; }
            editor.save();
            if (typeof initialized === 'function') initialized.apply(this, arguments);
        };
        return tinymce.init(opts);
    };
})(window.Dcat, window.jQuery, window.tinymce);
