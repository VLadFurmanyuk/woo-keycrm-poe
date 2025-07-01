<?php

if(file_exists('custom-property-handler.php'))
    include 'custom-property-handler.php';

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

function globalConvert_kcrm ($path, $parameters)
{
    switch ($path) {
        case '/orders/create';
            $parameters['order'] = covertOrder_kcrm($parameters['order'], $parameters['source']);
            $parameters['url'] = '/order';
            return $parameters;
            break;
        case '/reference/delivery-types';
            $parameters['url'] = '/order/delivery-service';
            $parameters['limit'] = '50';
            $parameters['page'] = '1';
            return $parameters;
            break;
        case '/reference/payment-types';
            $parameters['url'] = '/order/payment-method';
            $parameters['limit'] = '50';
            $parameters['page'] = '1';
            return $parameters;
            break;
        case '/api-versions';
            $parameters['url'] = '/order/tag';
            $parameters['limit'] = '50';
            $parameters['page'] = '1';
            return $parameters;
            break;
        case '/reference/statuses';
            $parameters['url'] = '/order/status';
            $parameters['limit'] = '50';
            $parameters['page'] = '1';
            return $parameters;
            break;
        case '/reference/order-methods';
            $parameters['url'] = '/order/source';
            $parameters['filter'] = ['driver' => 'wordpress'];
            $parameters['limit'] = '50';
            $parameters['page'] = '1';
            return $parameters;
            break;
    }


//    return $result;
}

function covertOrder_kcrm ($order, $source)
{
    
    global $woocommerce;

    // WC_Keycrm_Logger::add(sprintf("order data: %s", json_encode($order, JSON_UNESCAPED_UNICODE)));

    $order = json_decode($order, 1);
    $wcOrder = wc_get_order($order['externalId']);


    
    WC_Keycrm_Logger::add(sprintf("order data: \n\n%s\n", json_encode($order, JSON_UNESCAPED_UNICODE)));
    WC_Keycrm_Logger::add(sprintf("wcOrder data: \n\n%s\n", json_encode($wcOrder->get_data(), JSON_UNESCAPED_UNICODE)));
    $wcItems = [];
    foreach ($wcOrder->get_items() as $item_id => $item) {
        $wcItems[$item_id] = $item;
        // prevent combined properties for products with the same SKU
        $usedItems[$item_id] = false;
        WC_Keycrm_Logger::add(sprintf("wcOrderItem data: \n\n%s\n", json_encode($item->get_data(), JSON_UNESCAPED_UNICODE)));
        WC_Keycrm_Logger::add(sprintf("wcOrderItemProduct data: \n\n%s\n", json_encode(wc_get_product($item->get_product())->get_data(), JSON_UNESCAPED_UNICODE)));
    }


    // new WooCommerce 3.7+
    if (isset($wcOrder->get_coupon_codes)) {
        $cupon = $wcOrder->get_coupon_codes();
    } else if (isset($wcOrder->get_used_coupons)) { // old WooCommerce <3.7
        $cupon = $wcOrder->get_used_coupons();
    }
    $address = !empty($wcOrder->get_shipping_address_1()) ? $wcOrder->get_shipping_address_1() : $wcOrder->get_billing_address_1();
    $address2 = $wcOrder->get_shipping_address_2();
    $user_callback = isset($_POST['user-callback']) && $_POST['user-callback'] == 'on' ? 'Ні' : 'Так';
    $order_comments = $wcOrder->get_customer_note() ? $wcOrder->get_customer_note() : '' ;
    $mush_ref = $wcOrder->get_meta('_mush_ref') ?: '-';
    $cart_items = WC()->cart->get_cart();
    
    // Initialize an empty array for the new data
    $grav_array = array();

    // Iterate through the cart items
    foreach ($cart_items as $cart_item_key => $cart_item) {
        // Get the product ID
        $product_id = $cart_item['product_id'];

        // Get the value of the custom field "inscr" (if it exists)
        $inscr = isset($cart_item['inscr']) ? $cart_item['inscr'] : '';

        // Get the value of another custom field "inscr_value" (if it exists)
        $inscr_value = isset($cart_item['inscr_value']) ? $cart_item['inscr_value'] : '';

        // Add a new entry to the array
        $grav_array[] = array(
            'product_id' => $product_id,
            'inscr' => $inscr,
            'inscr_value' => $inscr_value
        );
    }


    $kItems = [];
    $k_props = [];
    $l = 0;
    $count = 0;
    foreach ($order['items'] as $itemKey => $item) {
        $itemProduct = wc_get_product($item['offer']['externalId']);
        // WC_Keycrm_Logger::add(sprintf("itemProduct: \n\n%s\n", json_encode($itemProduct->get_data(), JSON_UNESCAPED_UNICODE)));
        $stock_status = $itemProduct->get_stock_status();
        $stock_status_text = 'В наявності';
        if ($stock_status == 'onbackorder') {
            $stock_status_text = 'Передзамовлення';
        }
        $itemImage = false;
        if ($wcItems) {

            foreach ($usedItems as $i => $value) {
                $wcProduct = wc_get_product($wcItems[$i]->get_product());
                // WC_Keycrm_Logger::add(sprintf("wc_get_product: \n\n%s\n", json_encode($wcProduct->get_data(), JSON_UNESCAPED_UNICODE)));

                if($wcProduct && $wcProduct->get_id() == $item['offer']['externalId'] && !$usedItems[$i]){
                    $wcItemMetaData = $wcItems[$i]->get_meta_data();

                    if (!empty($wcItemMetaData)){
                        foreach ($wcItemMetaData as $attributeIndex => $attributeValue) {
                            $attributeValueData = $attributeValue->get_data();

                            // if (is_string($attributeValueData['value'])) {
                            //     $k_props[] = [
                            //         'name' => $attributeValueData['key'],
                            //         'value' => $attributeValueData['value']
                            //     ];
                            // } else if (function_exists('customPropertyHandler')) {
                            //     $k_props = array_merge($k_props, customPropertyHandler($attributeValueData));
                            // } else {
                            //     WC_Keycrm_Logger::add(sprintf("WARNING! Only STRING AttributeValueData is supported. Given: \n\n%s", json_encode($attributeValueData, JSON_UNESCAPED_UNICODE)));
                            // }
                        }
                    }
                    if (wp_get_attachment_image_src($wcProduct->get_image_id(), 'full')) {
                        $itemImage = wp_get_attachment_image_src($wcProduct->get_image_id(), 'full')[0];
                    }
                    $usedItems[$i] = true;
                    break;
                }
            }
        }

        $price_grav = 0;
        $name_grav = 'Додаткове тиснення ініціалів клієнта';
        if($grav_array[$l]['inscr'] === '1'){
            $price_grav = 300;
        }
        if($grav_array[$l]['inscr'] === '2'){
            $price_grav = 600;
            $name_grav = 'Тиснення повного імя\прізвища';
        }
        
        $comment_product = '';
        if( $grav_array[$l]['inscr'] ) {
            $comment_product = $name_grav . ': ' .$grav_array[$l]['inscr_value'] . '. ';
            if ($stock_status == 'onbackorder') {
                $comment_product .= 'Наявність товару: Передзамовлення. ';
            }
        } elseif ($stock_status == 'onbackorder') {
            $comment_product = 'Наявність товару: Передзамовлення. ';
        }
        
        $kItems[$count] = [
            'price' => $item['initialPrice'] - $price_grav,
            // 'discount_percent' => $item['quantity'], #todo не найдено моделирования
            'discount_amount' => $item['discountManualAmount'],
            'quantity' => $item['quantity'],
            // 'name' => $item['productName'],
            'comment' => $comment_product,
            // 'picture' => substr(get_the_post_thumbnail_url($item['offer']['externalId']), 0, 4) === 'http' ? get_the_post_thumbnail_url($item['offer']['externalId']) : ($itemImage ? $itemImage : null)
        ];

        if ($itemProduct && $itemProduct->get_sku() != '') {
            $kItems[$count]['sku'] = $itemProduct->get_sku(); // todo Нужно выводить в класс или в функцию отдельно вне модуля
        }
        // if (!empty($k_props)) {
        //     $kItems[$count]['properties'] = $k_props;
        // }
        if($grav_array[$l]['inscr']){
            // print_r($grav_array[$count]['inscr'] );
            $count++;
    
                $kItems[$count] = [
                    'price' => $price_grav,
                    // 'discount_percent' => $item['quantity'], #todo не найдено моделирования
                    'discount_amount' => $item['discountManualAmount'],
                    'quantity' => $item['quantity'],
                    'name' => $name_grav,
                    'comment' => $grav_array[$l]['inscr'] ? $grav_array[$l]['inscr_value'] : '',
                    // 'picture' =>  null
                ];
            
        }


        // $k_props = array();
        $l++;
        $count++;
    }
    

    // print_r($kItems);
    // die();

    $k_order = [
        'source_uuid' => $order['externalId'], //'4815162342',
        'source_id' => (int)$source, //11, //'4815162342',
        'status_id' => (int)$order['status'], //1,
        'promocode' => isset($cupon) && isset($cupon[0]) ? $cupon[0] : '', //'MERRYCHRISTMAS',
        'total_discount' => $order['discountManualAmount'], //30.5,
        'shipping_price' => $order['delivery']['cost'] ? $order['delivery']['cost'] : 0, //2.5,
        'manager_comment' => $order['managerComment'] ? $order['managerComment'] : '', //NULL,
        'buyer_comment' =>  $order_comments, //'Hello from buyer',
        // 'gift_message' => $order['id'], //'Happy Birthday Charlie',
        // 'is_gift' => $order['id'], //true,
        'ordered_at' => $order['createdAt'], //'2020-05-16 17:00:07',
        'buyer' => [
            'full_name' =>
              $order['firstName'] .
              ($wcOrder->get_meta('patronymic') ? ' ' . $wcOrder->get_meta('patronymic') : ''). ' '
              . $order['lastName'],
            // our user guide skipped email
            'email' => ($order['email'] !== 'skip@dummyemail.com' ? $order['email'] : ''),
            'phone' => $order['phone'],
        ],
        'shipping' => [
            'shipping_address_city' => $order['delivery']['address']['city'] ? $order['delivery']['address']['city'] : $wcOrder->get_shipping_city(),
            'shipping_address_country' => $order['countryIso'] ? $order['countryIso'] : $wcOrder->get_shipping_country(),
            'shipping_address_region' => $order['delivery']['address']['region'] ? $order['delivery']['address']['region'] : $wcOrder->get_shipping_state(),
            'shipping_address_zip' => $order['delivery']['address']['index'] ? $order['delivery']['address']['index'] : $wcOrder->get_shipping_postcode(),
            'shipping_receive_point' => $address. ' '. $address2,
            'recipient_phone' => $wcOrder->get_shipping_phone() ?: $wcOrder->get_billing_phone(),
        ],
        'marketing' => [
            'utm_source' => $wcOrder->get_meta('_wc_order_attribution_utm_source') ?: '',
            'utm_medium' => $wcOrder->get_meta('_wc_order_attribution_utm_medium') ?: '',
            'utm_campaign' => $wcOrder->get_meta('_wc_order_attribution_utm_campaign') ?: '',
            'utm_term' => $wcOrder->get_meta('_wc_order_attribution_utm_term') ?: '',
            'utm_content' => $wcOrder->get_meta('_wc_order_attribution_utm_content') ?: '',
        ],
        'products' => $kItems,
        'payments' => [
            [
                'payment_method_id' => (int)$order['payments'][0]['type'], //integer
                'amount' => $wcOrder->get_total(),
                // 'description' => $order['delivery']['index'], #todo не найдено аналога в CMS
                'payment_date' => !isset($order['payments'][0]['status']) ? null : date('Y-m-d H:i:s'), // дата оплаты. Признак оплаты в WP  явно не определен
                'status' => $wcOrder->get_total() > 0 ? 'not_paid' : 'paid',
            ]
        ],
        'custom_fields' => [
            [
                'uuid' => 'OR_1001',
                'value' =>  $user_callback,
            ], 
            [
                'uuid' => 'OR_1005',
                'value' => $mush_ref,
            ],
        ],
        
    ];
// $all_meta = $wcOrder->get_meta_data();
// echo '<pre>';
// print_r($mush_ref);


// echo '</pre>';
//         print_r($k_order);
//     die();
    
    if (isset($order['delivery']['code'])) {
        $k_order['shipping']['delivery_service_id'] = (int)$order['delivery']['code'];
    }
    if ($order['payments'][0]['type'] == null){
        $k_order['payments'] = [];
    }
    WC_Keycrm_Logger::add(sprintf("KeyCRM Order data: %s", json_encode($k_order, JSON_UNESCAPED_UNICODE)));
    return json_encode($k_order);
}


function allowedPath($path)
{
    $check =  in_array(
        $path,
        [
            '/reference/delivery-types',
            '/reference/payment-types',
            '/reference/statuses',
            '/api-versions',
            '/orders/create',
            '/reference/order-methods',
        ]
    );
    return $check;
}

function convertResponce($responseBody, $path){
    $body = json_decode($responseBody, 1);
    switch ($path) {
        case '/reference/delivery-types':
            foreach ($body['data'] as $bodyItemKey => $bodyItem){
                $body['deliveryTypes'][$bodyItemKey]['code'] = $bodyItem['id'];
                $body['deliveryTypes'][$bodyItemKey]['name'] = $bodyItem['name'];
            }
            unset($body['data']);
            break;
        case '/reference/payment-types':
            foreach ($body['data'] as $bodyItemKey => $bodyItem){
                $body['paymentTypes'][$bodyItemKey]['code'] = $bodyItem['id'];
                $body['paymentTypes'][$bodyItemKey]['name'] = $bodyItem['name'];
            }
            unset($body['data']);
            break;
        case '/reference/statuses':
            foreach ($body['data'] as $bodyItemKey => $bodyItem){
                $body['statuses'][$bodyItemKey]['code'] = $bodyItem['id'];
                $body['statuses'][$bodyItemKey]['name'] = $bodyItem['name'];
            }
            unset($body['data']);
            break;
        case '/reference/order-methods':
            foreach ($body['data'] as $bodyItemKey => $bodyItem){
                $body['orderMethods'][$bodyItemKey]['code'] = $bodyItem['id'];
                $body['orderMethods'][$bodyItemKey]['name'] = $bodyItem['name'];
                if (!$bodyItem['deleted_at']) {
                    $body['orderMethods'][$bodyItemKey]['active'] = true;
                }
            }
            unset($body['data']);
            break;

    }
    return json_encode($body);
}