<?php

return [

    'postal_labels'         => 'Postal Label|Postal Labels',
    'sender'                => 'Sender',
    'receiver'              => 'Receiver',
    'sender_info'           => 'Sender information',
    'receiver_info'         => 'Receiver information',
    'receivers'             => 'Receivers',
    'name'                  => 'Name',
    'address'               => 'Address',
    'phone'                 => 'Phone',
    'zip_code'              => 'Postal Code',
    'print_date'            => 'Print Date',
    'order_date'            => 'Order Date',
    'reference'             => 'Reference',
    'template'              => 'Template',
    'default_template'      => 'Default Template',
    'per_page'              => ':count per page',
    'download'              => 'Download Postal Label',
    'download_labels'       => 'Download Postal Labels',
    'print_labels'          => 'Print Postal Labels',
    'create_for_customer'   => 'Postal Label',
    'add_manual_receiver'   => 'Add a manual receiver',
    'remove_manual_receiver' => 'Remove manual receiver',
    'manual_receiver'       => 'Manual receiver',
    'fragile'               => 'Fragile',
    'thanks'                => 'Thank you for your purchase',

    'templates' => [
        'post'              => 'National Post',
        'express'           => 'Express',
        'grid'              => 'Grid',
        'card'              => 'Full Page',
        'bordered'          => 'Bordered',
        'simple'            => 'Simple',
    ],

    'business_types' => [
        'general'           => 'General business',
        'online_shop'       => 'Online shop',
        'retail'            => 'Retail store',
        'services'          => 'Services',
    ],

    'defaults' => [
        'shipping_method'   => 'Express Post',
        'fragile_text'      => 'Fragile, please handle with care',
        'footer'            => 'If you cannot find the address, please call the receiver. Thank you, dear postman.',
    ],

    'form_description' => [
        'general'           => 'Select the customers that labels are created for. One label is created for each customer.',
        'manual'            => 'Or enter a receiver that is not saved as a customer.',
        'receiver'          => 'Receiver details printed on the label.',
        'template'          => 'Choose the design the labels are printed with.',
    ],

    'settings' => [
        'name'              => 'Postal Labels',
        'description'       => 'Create postal labels from customer and seller details',
        'search_keywords'   => 'postal, label, shipping, post, sender, receiver, shop, online shop',
        'enabled'           => 'Enable postal labels',
        'shop_name'         => 'Shop name',
        'shipping_method'   => 'Shipping method',
        'show_fragile'      => 'Show fragile note',
        'fragile_text'      => 'Fragile note',
        'footer'            => 'Note for the postman',
        'website'           => 'Website',
        'instagram'         => 'Instagram',
        'whatsapp'          => 'WhatsApp',
        'content'           => 'Label content',
        'show_logo'         => 'Show company logo',

        'form_description' => [
            'general'       => 'Turn postal labels on or off. When the company is an online shop they are turned on by default.',
            'template'      => 'The default design used for postal labels, including the label downloaded from an invoice.',
            'sender'        => 'Sender details printed on labels. Empty fields use the company details.',
            'content'       => 'Texts printed on the labels.',
        ],
    ],

    'business_type'         => 'Business type',

    'messages' => [
        'created'           => ':count postal label(s) created.',
        'disabled'          => 'Postal labels are disabled. Enable them in Settings > Postal Labels.',
        'receiver_required' => 'Select at least one customer or enter a receiver name.',
        'no_address'        => 'This customer has no address.',
        'download_created'  => 'Download the created labels',
    ],

    'empty' => [
        'title'             => 'No postal labels yet',
        'description'       => 'Create shipping labels for one or several customers at once and print them with one of the templates.',
    ],

];
