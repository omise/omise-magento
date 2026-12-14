
# Omise Magento Security Instructions

## Production URL Security

Approved production endpoints:
- Official Omise CDN endpoint.
- Official Omise API endpoint.
- Official Omise Vault endpoint.
- Official Omise Checkout Page endpoint.

## Non-Production URL Security

The following endpoint categories must not be committed
into production source code:

- Omise CDN staging endpoint.
- Omise API staging endpoint.
- Omise Vault staging endpoint.
- Omise Checkout Page staging endpoint.

## Review Requirements

- Never commit staging URLs into production source code.
- Review changes to all four Omise endpoints.
- Check URL changes in PHP, XML, HTML and test fixtures.
- Flag accidental replacement of production URLs.
- Ensure production URLs are restored before committing.
- Do not commit local URL conversion utilities containing
  staging endpoints into the payment module repository.

## API Credential Security

- Never commit Omise secret API keys.
- Never commit private keys or access tokens.
- Never hardcode production credentials.
- Use approved configuration mechanisms for credentials.

## Testing

- Keep external payment API calls mocked.
- Never use production credentials in automated tests.
- Review environment URL changes in test fixtures.
