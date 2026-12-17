# User

The starter User stores the normalized unique email, hashed password, role list, profile name and authentication version. Public registration always creates a customer. A trusted console command provisions Admin access. Logout and password reset increment the authentication version and invalidate earlier JWTs. Account responses omit credentials.


Staff roles are assigned by super-admins. A change advances authVersion and is audited. See admin-contract.md.
