# Description of New Functionality in the woo-keycrm-poe Plugin
The woo-keycrm-poe plugin has been updated to enhance integration between WooCommerce and KeyCRM. Below are the key new features:

## 1. Support for Referral Codes (_mush_ref):
- Added support for the custom field OR_1005, which transfers the referral code (_mush_ref) from WooCommerce to KeyCRM.
- Enables tracking of order sources for marketing analysis.

## 2. Improved Handling of Custom Fields:
- Added the OR_1001 field for callback preferences (Yes/No) and OR_1005 for referral codes.
- Provides flexibility for transmitting business-specific data to KeyCRM.

## 3. Enhanced Engraving Support:
- Automatically adds products with engraving (inscr, inscr_value) to the KeyCRM order with appropriate pricing (300 or 600) and comments.
- Includes product availability status (e.g., "Pre-order").

## 4. Flexibility with Custom Configurations:
- Supports the inclusion of a custom-property-handler.php file for additional processing of product attributes.

These enhancements make the plugin a more effective tool for synchronizing orders and analyzing data between WooCommerce and KeyCRM.
