# 4.1.3
- Security: Fix SQL injection vulnerabilities in database queries

# 4.1.2
- TaxCode and customer exemption code dropdowns now work when credentials are configured only on a specific sales channel (not at the global level) — credentials are automatically taken from the first sales channel that has them set
- Commit, void and refund calls are no longer sent to Avalara when tax calculation is disabled or the shipping country is outside the configured calculation mode

# 4.1.1
- Tax code dropdown now correctly displays a previously saved value that falls outside the initial 500-result window
- Added "Default Taxable" as the first option in the tax code dropdown (shown as "Standard steuerpflichtig" in German)

# 4.1.0
- LineItem id in commited Avalara document is number 1-2-3-etc
- Document date in refund is original order date now
- New API version header in Avalara calls
- Company look up code is a dropdown now.
- TaxCode for category and product is now a dropdown with search
- Exemption code for customer is now a dropdown with search

# 4.0.2
- Reduce Avalara address validation amount

# 4.0.1
- Update from 6.6 version added

# 4.0.0
- Shopware 6.7 compatibility

# 3.0.9
- Fix for settings viewability

# 3.0.8
- Validation now runs without redirection to address edit page
- Disable tax calculation in admin panel

# 3.0.7
- Improved logs
- Language for Order State mapping

# 3.0.6
- Duplicate error fix

# 3.0.5
- Improved error handling

# 3.0.4
- SalesChannel-based config
 
# 3.0.3
- Guzzle lib update

# 3.0.2
- Unnecessary validation fix

# 3.0.1
- Order number validation fix

# 3.0.0
- Shopware 6.6 compatibility

# 2.0.4
- Config fix

# 2.0.3
- Voucher update 

# 2.0.2
- Address validation store-api 

# 2.0.1
- Option for headless mode 

# 2.0.0
- Shopware 6.5 compatibility

# 1.1.6
- Option to block cart if Avalara tax not calculated

# 1.1.5
- Prevent error when $_SERVER[REQUEST_URI] is not set

# 1.1.4
- Guests can edit invalid address

- # 1.1.3
- Subshop config split

# 1.1.2
- Improves Test Connection button

# 1.1.1
- Added TaxCode mapping
- Added discounts

# 1.1.0
- First version of the Avalara integrations for Shopware 6
