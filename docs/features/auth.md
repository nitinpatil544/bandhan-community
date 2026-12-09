# Authentication (Free)

Login/register popup plus an optional login wall that hides the community from logged-out visitors.

## How to use

- **Visitors:** click **Log in / Sign up** on the dashboard; a popup handles login and registration without leaving the page.
- **Admins:** approve pending users from **Bandhan Community → Members** when approval is required.

## Admin settings

- `bndc_allow_registration` — allow new sign-ups.
- `bndc_auth_require_approval` — new accounts need admin approval before access.
- `bndc_auth_login_wall` — logged-out visitors see only the login screen.

## Developer reference

- Shortcodes: `[bndc_login]`, `[bndc_register]`.
- Filters: `bndc_auth_allow_register`, `bndc_auth_default_role`, `bndc_auth_login_wall`, `bndc_auth_require_approval`, `bndc_auth_send_approval_email`.
- Actions: `bndc_auth_user_registered`, `bndc_auth_user_pending`, `bndc_auth_user_approved`, `bndc_auth_user_rejected`.
- Module: `includes/Modules/Auth/AuthModule.php`.
