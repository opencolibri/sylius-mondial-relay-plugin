# Mondial Relay for Sylius

Mondial Relay pickup points ("Points Relais") for Sylius 2. The plugin is a provider of the
[Setono pickup point plugin](https://github.com/Setono/SyliusPickupPointPlugin): Setono renders the pickup point
choice at checkout, validates it and stores it on the shipment; this plugin finds the Mondial Relay points near the
shipping address.

Optionally, it also creates the Mondial Relay shipments and their PDF labels from the admin, through the
[BitBag shipping export plugin](https://github.com/BitBagCommerce/SyliusShippingExportPlugin): see
[Shipping labels](#shipping-labels-optional).

## Requirements

| Plugin | Sylius | PHP  | Setono pickup point plugin |
|--------|--------|------|----------------------------|
| 1.x    | ^2.0   | 8.2+ | ^2.0                       |

The PHP `soap` extension, and a Mondial Relay merchant account: its brand code ("code enseigne") and private key
("clé privée").

## Installation

### Step 1: Install the Setono pickup point plugin

Follow [its installation](https://github.com/Setono/SyliusPickupPointPlugin#installation): routes, the
`ShippingMethod` and `Shipment` resources, the database migration, the validation groups and the assets.

> Until the Setono plugin 2.0 is stable, allow its alpha in your `composer.json`:
> `composer require setono/sylius-pickup-point-plugin:^2.0@alpha`.

### Step 2: Install this plugin

```bash
composer require opencolibri/sylius-mondial-relay-plugin
```

Enable it in `config/bundles.php`, alongside the Setono plugin it requires (their order does not matter):

```php
return [
    // ...
    Setono\SyliusPickupPointPlugin\SetonoSyliusPickupPointPlugin::class => ['all' => true],
    OpenColibri\SyliusMondialRelayPlugin\OpenColibriSyliusMondialRelayPlugin::class => ['all' => true],
];
```

### Step 3: Configure your Mondial Relay account

```yaml
# config/packages/opencolibri_sylius_mondial_relay.yaml
opencolibri_sylius_mondial_relay:
    brand: '%env(MONDIAL_RELAY_BRAND)%'
    private_key: '%env(MONDIAL_RELAY_PRIVATE_KEY)%'
    # limit: 10    # relay points offered at checkout, nearest first (1 to 30)
    # timeout: 5   # seconds to wait for Mondial Relay before showing no relay point
```

```dotenv
# .env.local
MONDIAL_RELAY_BRAND=XXXXXXXX
MONDIAL_RELAY_PRIVATE_KEY=XXXXXXXX
```

### Step 4: Use it on a shipping method

In the admin, edit a shipping method and set its **Pickup point provider** to **Mondial Relay**. The shoppers who
choose it at checkout then pick one of the Mondial Relay points near their shipping address.

Several shipping methods can use pickup points, each with its own provider (Mondial Relay, GLS, PostNord…): each
method shows the points of its provider, and a provider that fails only empties its own list.

## Mock mode (tests, demos, local development)

Without a Mondial Relay account, enable the mock: the plugin then answers with fixed fictional relay points instead of
calling Mondial Relay, and needs no credentials. The provider stays `mondial_relay`, so the shipping method is the same
as in production, and only the network call is replaced.

```yaml
# config/packages/opencolibri_sylius_mondial_relay.yaml
when@dev:
    opencolibri_sylius_mondial_relay:
        mock: true

when@test:
    opencolibri_sylius_mondial_relay:
        mock: true
```

The mock ignores `brand` and `private_key` (and the `labels` credentials), but Symfony still resolves the environment variables they reference: keep
them defined (an empty value in `.env` is enough), or configure the credentials under `when@prod` only. The plugin
refuses to start with the mock enabled in the `prod` environment.

The answers are fixed, so tests can target a point:

- a search returns up to five relay points, nearest first, with the postal code, city and country of the shipping
  address;
- a point's number is the postal code followed by its rank (`750101` is the first point of 75010), and a lookup by
  number returns the same point, without its city;
- the postal code `00000` fails like an unreachable web service, to try the checkout without relay points.

## How it works

The plugin calls the `WSI4_PointRelais_Recherche` method of the Mondial Relay SOAP web service (API v1): the REST
API v2 (Connect) has no relay point search. `MondialRelayClientInterface` can also be used on its own, outside the
checkout.

The labels use the shipment API (v2, "Connect", REST with XML). With `labels` enabled, `ShipmentClientInterface` can
also be used on its own, without the BitBag admin.

When Mondial Relay cannot be reached or rejects the request (wrong credentials, unknown postal code…), the error is
logged and the checkout shows no relay point for the method, without blocking the other methods.

## Shipping labels (optional)

The plugin can register the shipments with Mondial Relay and download their PDF labels, from the admin. This part is
optional: it needs the [BitBag shipping export plugin](https://github.com/BitBagCommerce/SyliusShippingExportPlugin)
(`bitbag/shipping-export-plugin` 4.x), which this plugin does not require, and stays off until you enable `labels`.

### Step 1: Install the BitBag shipping export plugin

Follow [its installation](https://github.com/BitBagCommerce/SyliusShippingExportPlugin/blob/master/doc/installation.md):
bundle, configuration import, admin routes and database migration.

### Step 2: Get the credentials of the shipment API

Shipments go through the Mondial Relay shipment API (v2, "Connect"), whose credentials are not the brand code and
private key of the relay point search. In [Connect](https://connect.mondialrelay.com), give your user the
"Configuration des API" right (Administration > Gestion des utilisateurs), log in again, then open
"Configuration des API", select "API Version V2.0" and generate the credentials.

### Step 3: Enable the labels

```yaml
# config/packages/opencolibri_sylius_mondial_relay.yaml
opencolibri_sylius_mondial_relay:
    brand: '%env(MONDIAL_RELAY_BRAND)%'
    private_key: '%env(MONDIAL_RELAY_PRIVATE_KEY)%'
    labels:
        login: '%env(MONDIAL_RELAY_API_LOGIN)%'
        password: '%env(MONDIAL_RELAY_API_PASSWORD)%'
        # customer_id: XXXXXXXX  # the customer id of the API, the brand code by default
        # sandbox: true          # use the Mondial Relay test environment, with its own credentials
        # timeout: 10            # seconds to wait for the shipment API
```

```dotenv
# .env.local
MONDIAL_RELAY_API_LOGIN=XXXXXXXX@business-api.mondialrelay.com
MONDIAL_RELAY_API_PASSWORD=XXXXXXXX
```

The plugin refuses to start with `labels` enabled when the BitBag bundle is missing.

### Step 4: Configure the shipping gateway

In the admin, under **Shipping gateways**, create a **Mondial Relay** gateway: choose the shipping methods it ships,
the sender printed on the labels, the label format (10x15, A4 or A5), the unit of your product weights and the
weight of a parcel whose products have none. The credentials stay in your configuration, never in the database.

### Exporting the shipments

Once an order is placed with one of these shipping methods, its shipment appears under **Export shipments**. Exporting
it:

- registers the shipment with Mondial Relay: delivered to the relay point chosen at checkout (`24R`) when the
  shipping method uses the Mondial Relay pickup point provider, at home (`HOM`, which needs the phone number of the
  customer) otherwise, dropped off by you (`CCC`);
- saves the PDF label, downloadable from the export list;
- sets the Mondial Relay shipment number as the tracking code of the Sylius shipment, unless one is already set.

When Mondial Relay refuses the shipment, the export stays to do and the admin shows the reason Mondial Relay gave
(invalid phone number, unknown relay point…).

The names and addresses are sent in upper-case ASCII, accents removed, cut to the lengths the API accepts, and the
national phone numbers are written with their calling code (`06 12 34 56 78` becomes `+33612345678`).

### Mock mode

With `mock: true`, the labels need no credentials either: a shipment gets a fictional 8-digit number (the same for the
same order) and a one-page PDF label marked "MOCK"; a customer with the postal code `00000` is refused, to try the
error message.

## Development

```bash
composer install
vendor/bin/phpunit
vendor/bin/phpstan analyse
```
