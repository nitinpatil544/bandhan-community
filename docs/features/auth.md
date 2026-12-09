# Authentication (Free)

Login/register popup plus an optional login wall that hides the community from logged-out visitors.

## How to use

- **Visitors:** click **Log in / Sign up** on the dashboard; a popup handles login and registration without leaving the page.
- **Admins:** approve pending users from **Bandhan Community → Members** when approval is required.

## Admin settings

- `bc_allow_registration` — allow new sign-ups.
- `bc_auth_require_approval` — new accounts need admin approval before access.
- `bc_auth_login_wall` — logged-out visitors see only the login screen.

## Developer reference

- Shortcodes: `[bc_login]`, `[bc_register]`.
- Filters: `bc_auth_allow_register`, `bc_auth_default_role`, `bc_auth_login_wall`, `bc_auth_require_approval`, `bc_auth_send_approval_email`.
- Actions: `bc_auth_user_registered`, `bc_auth_user_pending`, `bc_auth_user_approved`, `bc_auth_user_rejected`.
- Module: `includes/Modules/Auth/AuthModule.php`.
