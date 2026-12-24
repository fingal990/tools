<?php

namespace App\Enums;

/**
 * What an admin role may do. Checked by the model policies.
 */
enum AdminPermission: string
{
    case ManageCatalog = 'manage_catalog';
    case ViewOrders = 'view_orders';
    case FulfillOrders = 'fulfill_orders';
    case ManageOrders = 'manage_orders';
    case ManageCustomers = 'manage_customers';
    case ManageShipping = 'manage_shipping';
    case ManageContent = 'manage_content';
    case ManagePromotions = 'manage_promotions';
    case ManageMedia = 'manage_media';
    case ViewReports = 'view_reports';
    case ManageSettings = 'manage_settings';
    case ManageAdmins = 'manage_admins';
}
