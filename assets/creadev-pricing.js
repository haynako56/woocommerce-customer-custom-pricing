
jQuery(document).ready(function($){
    $('.creadev-edit-form').on('submit', function(e) {
        e.preventDefault();
    
        let form = jQuery(this);
        let data = {
            action: 'creadev_update_price',
            security: form.find('input[name="creadev_nonce"]').val(),
            user_id: form.data('user-id'),
            product_id: form.data('product-id'),
            custom_price: form.find('input[name="custom_price"]').val()
        };
    
        jQuery.post(ajaxurl, data, function(response) {
            if (response.success) {
                alert('✅ ' + response.data.message);
                tb_remove(); // close thickbox
                location.reload(); // refresh table
            } else {
                alert('❌ ' + response.data.message);
            }
        });
    });

    $('.my-searchable-select-ajax').select2({
        width: '40%',
        placeholder: 'Search for product',
        minimumInputLength: 3, // Minimum characters to start searching
        ajax: {
            url: ajaxurl, // WordPress's built-in AJAX URL
            dataType: 'json',
            method: 'GET',
            delay: 250,
            data: function(params) {
                return {
                    action: 'my_custom_select_search', // AJAX action hook
                    q: params.term, // search term
                };
            },
            processResults: function(data) {
                return {
                    esults: data
                };
            },
            cache: true
        }
    });
})
