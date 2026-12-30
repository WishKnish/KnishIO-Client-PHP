<div style="text-align:center">
  <img src="https://raw.githubusercontent.com/WishKnish/KnishIO-Technical-Whitepaper/master/KnishIO-Logo.png" alt="Knish.IO: Post-Blockchain Platform" />
</div>
<div style="text-align:center">info@wishknish.com | https://wishknish.com</div>

# Knish.IO PHP Client SDK

This is the official PHP implementation of the Knish.IO client SDK. Its purpose is to expose class libraries for building and signing Knish.IO Molecules, composing Atoms, generating Wallets, and much more.

## Installation

The SDK can be installed via Composer:

```bash
composer require wishknish/knishio-client-php
```

**Requirements:**
- PHP 8.2 or higher
- Required extensions: `ext-json`, `ext-sodium`, `ext-mbstring`, and `ext-gmp` or `ext-bcmath`
- Composer for dependency management
- Recommended: `ext-ffi`, which runs the crypto natively (below)

### Native crypto: the bundled libkcore

The package ships the KnishIO Crypto Core (`kcore/<target>/`, for linux x64/arm64 glibc and
musl, macOS universal and Windows x64). With `ext-ffi` loaded, SHAKE256, the WOTS+ signature
chains and ML-KEM run in-process through it: deriving an OTS v2 wallet or signing a molecule
takes well under a millisecond instead of tens to hundreds. Nothing else is needed; results are
identical either way.

FFI must be allowed where the SDK runs. The default `ffi.enable=preload` allows it in the CLI but
not under php-fpm; there, set `ffi.enable=true` in php.ini to use the library.

`KNISHIO_KCORE` selects the backend: `auto` (default: use the library when it loads), `off`
(never) or `require` (throw `KcoreUnavailableException` if it cannot be loaded, so a deployment
cannot silently run the slow path). `KNISHIO_KCORE_LIB` points to a different copy of the library.
`PostQuantumCrypto::backend()` reports `kcore` or `noble-bridge-persistent`.

### Without ext-ffi: the Node ML-KEM helper

Without the library, SHAKE256 and WOTS+ run in pure PHP, and ML-KEM runs in one long-lived
Node.js helper per PHP process (`bin/noble-mlkem-bridge.js`, started on first use through
`proc_open`). That path needs Node.js 20.19 or higher on the `PATH` and `@noble/post-quantum` in
the package's own `node_modules`, which Composer does not install. Run this once after
`composer require` (and after each update of the package), from your project root:

```bash
(cd vendor/wishknish/knishio-client-php && npm ci --omit=dev)
```

With neither the library nor the helper's dependencies, every ML-KEM operation fails, including the
wallet an authorization signs with: `new Wallet($secret, 'AUTH')` throws `@noble/post-quantum not installed`.

After installation, include the autoloader in your project:

```php
<?php
require_once 'vendor/autoload.php';

use WishKnish\KnishIO\Client\KnishIOClient;
use WishKnish\KnishIO\Client\Libraries\Crypto;
use WishKnish\KnishIO\Client\Wallet;
```

### ML-DSA-87 (FIPS 204), experimental

`WishKnish\KnishIO\Client\Libraries\MlDsa87` provides ML-DSA-87: a public key from a 32-byte seed,
hedged signing (`::sign`, the default), the FIPS 204 deterministic variant (`::signDeterministic`,
for reproducible signatures; FIPS 204 prefers hedged signing where side channels matter) and
verification (`::verify`), each with an optional context string of up to 255 bytes.
`$wallet->getMlDsaPublicKey()` and `$wallet->signMlDsa($message)` use a key derived from the wallet.

This is a library-level primitive. Molecules are still signed with WOTS+; nothing on the ledger
uses ML-DSA, and the wallet key derivation may change before it does.

Backend: the bundled libkcore (Knish.IO Crypto Core 0.5.0) through ext-ffi; without ext-ffi, or
with a libkcore older than 0.3.0, ML-DSA runs in the Node.js helper and needs `@noble/post-quantum`
installed. Specification and test vectors: `docs/ML_DSA_SPECIFICATION.md` and
`sdks/shared-test-results/mldsa-vectors.json` in the KnishIOClientSDK repository.

## Basic Usage

The purpose of the Knish.IO SDK is to expose various ledger functions to new or existing applications.

There are two ways to take advantage of these functions:

1. The easy way: use the `KnishIOClient` wrapper class

2. The granular way: build `Atom` and `Molecule` instances and broadcast GraphQL messages yourself

This document will explain both ways.

## The Easy Way: KnishIOClient Wrapper

1. Include the wrapper class in your application code:
   ```php
   <?php
   use WishKnish\KnishIO\Client\KnishIOClient;
   ```

2. Instantiate the class with your node URI:
   ```php
   $client = new KnishIOClient('http://localhost:8000/graphql');
   $client->setCellSlug('my-cell-slug');
   ```

3. Request authorization token from the node:
   ```php
   $response = $client->requestAuthToken($secret);
   
   if ($response->success()) {
       // Authentication successful
       $authToken = $client->getAuthToken();
       echo "Authenticated successfully!\n";
   } else {
       throw new Exception('Authentication failed: ' . $response->reason());
   }
   ```

   (**Note:** The `$secret` parameter can be a salted combination of username + password, a biometric hash, an existing user identifier from an external authentication process, for example)

   The login uses the client's current cell. Pass `cellSlug: 'other-cell'` to switch, or `cellSlug: null` to sign in without one.

   `WalletSignatureException` means the ledger's current wallet for this identity was not made from this secret. Nothing was sent, because a session opened that way could not write.


4. Begin using `$client` to trigger commands described below...

### KnishIOClient Methods

- Query metadata for a **Wallet Bundle**. Omit the `$bundleHash` parameter to query your own Wallet Bundle:
  ```php
  $response = $client->queryBundle('c47e20f99df190e418f0cc5ddfa2791e9ccc4eb297cfa21bd317dc0f98313b1d');
  
  if ($response->success()) {
      $bundleData = $response->data();
      print_r($bundleData); // Raw Metadata
  }
  ```

- Query metadata for a **Meta Asset**:

  ```php
  $result = $client->queryMeta(
      metaType: 'Vehicle',
      metaId: null, // Meta ID
      key: 'LicensePlate',
      value: '1H17P',
      latest: true, // Limit meta values to latest per key
      throughAtom: true // Optional, query through Atom (default: true)
  );

  print_r($result); // Raw Metadata
  ```

- Writing new metadata for a **Meta Asset**:

  ```php
  $response = $client->createMeta(
      metaType: 'Pokemon',
      metaId: 'Charizard',
      metadata: [
          'type' => 'fire',
          'weaknesses' => [
              'rock',
              'water',
              'electric'
          ],
          'immunities' => [
              'ground',
          ],
          'hp' => 78,
          'attack' => 84,
      ]
  );

  if ($response->success()) {
      // Do things!
      echo "Metadata created successfully!\n";
  }

  print_r($response->data()); // Raw response
  ```

- Query Wallets associated with a Wallet Bundle:

  ```php
  $wallets = $client->queryWallets(
      bundleHash: 'c47e20f99df190e418f0cc5ddfa2791e9ccc4eb297cfa21bd317dc0f98313b1d',
      tokenSlug: 'FOO' // Optional, filter by token
  );

  print_r($wallets); // Raw response
  ```

- Declaring new **Wallets**:

  (**Note:** If Tokens are sent to undeclared Wallets, **Shadow Wallets** will be used (placeholder
  Wallets that can receive, but cannot send) to store tokens until they are claimed.)

  ```php
  $response = $client->createWallet('FOO'); // Token Slug for the wallet we are declaring

  if ($response->success()) {
      // Do things!
      echo "Wallet created successfully!\n";
  }

  print_r($response->data()); // Raw response
  ```

- Issuing new **Tokens**:

  ```php
  $response = $client->createToken(
      tokenSlug: 'CRZY', // Token slug (ticker symbol)
      amount: 100000000, // Initial amount to issue
      meta: [
          'name' => 'CrazyCoin', // Public name for the token
          'fungibility' => 'fungible', // Fungibility style (fungible / nonfungible / stackable)
          'supply' => 'limited', // Supply style (limited / replenishable)
          'decimals' => 2 // Decimal places
      ],
      units: [], // Optional, for stackable tokens
      batchId: null // Optional, for stackable tokens
  );

  if ($response->success()) {
      // Do things!
      echo "Token created successfully!\n";
  }

  print_r($response->data()); // Raw response
  ```

- Transferring **Tokens** to other users:

  ```php
  $response = $client->transferToken(
      bundleHash: '7bf38257401eb3b0f20cabf5e6cf3f14c76760386473b220d95fa1c38642b61d', // Recipient's bundle hash
      tokenSlug: 'CRZY', // Token slug
      amount: 100,
      units: [], // Optional, for stackable tokens
      batchId: null // Optional, for stackable tokens
  );

  if ($response->success()) {
      // Do things!
      echo "Token transferred successfully!\n";
  }

  print_r($response->data()); // Raw response
  ```

- Creating a new **Rule**:

  ```php
  $response = $client->createRule(
      metaType: 'MyMetaType',
      metaId: 'MyMetaId',
      rule: [
          // Rule definition
      ],
      policy: [] // Optional policy object
  );

  if ($response->success()) {
      // Do things!
      echo "Rule created successfully!\n";
  }

  print_r($response->data()); // Raw response
  ```

- Querying **Atoms**:

  ```php
  $response = $client->queryAtom([
      'molecularHash' => 'hash',
      'bundleHash' => 'bundle',
      'isotope' => 'V',
      'tokenSlug' => 'CRZY',
      'latest' => true,
      'limit' => 15,
      'offset' => 1
  ]);

  print_r($response->data()); // Raw response
  ```

- Working with **Buffer Tokens**:

  ```php
  // Deposit to buffer
  $depositResponse = $client->depositBufferToken(
      tokenSlug: 'CRZY',
      amount: 100,
      tradeRates: [
          [ 'tokenSlug' => 'OTHER_TOKEN', 'amount' => 0.5 ]
      ]
  );

  // Withdraw from buffer
  $withdrawResponse = $client->withdrawBufferToken(
      tokenSlug: 'CRZY',
      amount: 50
  );

  print_r([$depositResponse->data(), $withdrawResponse->data()]); // Raw responses
  ```

- Getting client fingerprint:

  ```php
  $fingerprint = $client->getFingerprint();
  echo $fingerprint . "\n";

  $fingerprintData = $client->getFingerprintData();
  print_r($fingerprintData);
  ```

### When the reply to a write is lost

A timeout or a dropped connection does not tell whether the ledger stored the molecule. The SDK sends
each molecule once and throws `UnknownOutcomeException` in that case. Do not repeat the call: ask what
happened to the molecule it already signed.

```php
use WishKnish\KnishIO\Client\Exception\UnknownOutcomeException;
use WishKnish\KnishIO\Client\Recovery\ProposalOutcome;

try {
    $response = $client->createMeta('Pokemon', 'Charizard', ['type' => 'fire']);
}
catch (UnknownOutcomeException $e) {
    $handle = $e->handle(); // $handle->toJson() can be stored; keep it as safe as a password

    $outcome = $client->resolveOutcome($handle);
    if ($outcome->status === ProposalOutcome::UNKNOWN) {
        // No answer about it: the identical molecule may be sent once more
        $response = $client->resubmit($handle);
    }
}
```

`pending` means the validator is still deciding: resolve it again later. This works without a session,
so a lost login is resolved the same way before signing in again.

Within one PHP process, the SDK's clients sign one molecule only at a signing position, whatever
becomes of it. After an accepted or rejected molecule the ledger normally reports a new position, and
the next write simply uses it. As long as it reports the old one, the client throws
`UnknownOutcomeException` instead of signing something else there. `molecularHash()` is the earlier
molecule, and `handle()` its handle, or null when it was accepted.

All clients of the process share this record, and it lasts until the process ends. **Another process
does not see it:** a second worker, a restarted script and, under PHP-FPM, every new request start
without it. If several of them write for one identity, let only one write at a time. Store the handle
of every write that was not accepted, and settle it with `resolveOutcome()` or `resubmit()` before the
next write.

That matters most when the write failed without being executed: the validator could not be reached
(a Guzzle `ConnectException`), or it refused the request with HTTP 400, 401, 403, 404, 413 or 429
(`InvalidResponseException`). The position is used up as soon as the molecule is signed. Do not build
the write again: once the cause is gone, send the same molecule.

```php
use WishKnish\KnishIO\Client\Recovery\RecoveryHandle;

catch (Exception $e) {
    $handle = RecoveryHandle::of($e); // null: nothing was signed, the write can simply be repeated
    if ($handle !== null) {
        $response = $client->resubmit($handle); // when the validator is reachable, or after waiting, for 429
    }
}
```

A write the ledger rejected returns a response, whose `recoveryHandle()` is the molecule. If the reason
was temporary (the validator was catching up, had stopped writing, or the cell was inactive), send it
again with `resubmit()`. Otherwise go on with the next write. Should the ledger still report the old
position then, this process cannot use it again.

This covers every molecule the SDK signs for you, also one you built and gave to
`createMoleculeMutation()`. One you sign yourself, with `new Molecule(...)` and `sign()`, is known only
once you submit it through a client, so keep track of its position yourself.

Without a live session, `resubmit()` signs in for that one request and drops the session, so call
`requestAuthToken()` before the next write. This is also the case after a 401. After a restart, read
the handle back with `RecoveryHandle::fromJson()` and call `setSecret()` first; if the molecule was
sent encrypted, also call `switchEncryption(true)`.

### Token amounts

Amounts are whole numbers in the signed 64-bit range. Pass an `int` or a decimal string; a float is
accepted only up to 2^53 - 1, and fractions throw `TransferAmountException`.

## Advanced Usage: Working with Molecules

For more granular control, you can work directly with Molecules:

- Create a new Molecule:
  ```php
  use WishKnish\KnishIO\Client\Molecule;
  
  $molecule = new Molecule($secret, $sourceWallet, $remainderWallet, $cellSlug);
  ```

- Create a custom Mutation:
  ```php
  use WishKnish\KnishIO\Client\Mutation\MutationProposeMolecule;
  
  $mutation = new MutationProposeMolecule($client, $molecule);
  ```

- Sign and check a Molecule:
  ```php
  $molecule->sign();
  try {
      $molecule->check();
      echo "Molecule validation passed!\n";
  } catch (\Exception $e) {
      echo "Molecule validation failed: " . $e->getMessage() . "\n";
  }
  ```

- Execute a custom Query or Mutation:
  ```php
  $response = $client->executeQuery($mutation);
  
  if ($response->success()) {
      echo "Molecule executed successfully!\n";
  }
  ```

## The Hard Way: DIY Everything

This method involves individually building Atoms and Molecules, triggering the signature and validation processes, and communicating the resulting signed Molecule mutation or Query to a Knish.IO node via GraphQL.

1. Include the relevant classes in your application code:
    ```php
    <?php
    use WishKnish\KnishIO\Client\{Molecule, Wallet, Atom};
    use WishKnish\KnishIO\Client\Libraries\Crypto;
    ```

2. Generate a 2048-symbol hexadecimal secret, either randomly, or via hashing login + password + salt, OAuth secret ID, biometric ID, or any other static value.

3. (optional) Initialize a signing wallet with:
   ```php
   $wallet = new Wallet(
       secret: $secret,
       token: $tokenSlug,
       position: $customPosition, // (optional) instantiate specific wallet instance vs. random
       characters: $characterSet // (optional) override the character set used by the wallet
   );
   ```

   **WARNING 1:** If ContinuID is enabled on the node, you will need to use a specific wallet, and therefore will first need to query the node to retrieve the `position` for that wallet.

   **WARNING 2:** The Knish.IO protocol mandates that all C and M transactions be signed with a `USER` token wallet.

4. Build your molecule with:
   ```php
   $molecule = new Molecule(
       secret: $secret,
       sourceWallet: $sourceWallet, // (optional) wallet for signing
       remainderWallet: $remainderWallet, // (optional) wallet to receive remainder tokens
       cellSlug: $cellSlug // (optional) used to point a transaction to a specific branch of the ledger
   );
   ```

5. Either use one of the shortcut methods provided by the `Molecule` class (which will build `Atom` instances for you), or create `Atom` instances yourself.

   DIY example:
    ```php
    // This example records a new Wallet on the ledger

    // Define metadata for our new wallet
    $newWalletMeta = [
        'address' => $newWallet->address,
        'token' => $newWallet->token,
        'bundle' => $newWallet->bundle,
        'position' => $newWallet->position,
        'batchId' => $newWallet->batchId,
    ];

    // Build the C isotope atom
    $walletCreationAtom = new Atom(
        position: $sourceWallet->position,
        walletAddress: $sourceWallet->address,
        isotope: 'C',
        token: $sourceWallet->token,
        metaType: 'wallet',
        metaId: $newWallet->address,
        meta: $newWalletMeta,
        index: $molecule->generateIndex()
    );

    // Add the atom to our molecule
    $molecule->addAtom($walletCreationAtom);

    // Adding a ContinuID / remainder atom
    $molecule->addContinuIdAtom();
    ```

   Molecule shortcut method example:
    ```php
    // This example commits metadata to some Meta Asset

    // Defining our metadata
    $metadata = [
        'foo' => 'Foo',
        'bar' => 'Bar'
    ];

    $molecule->initMeta(
        meta: $metadata,
        metaType: 'MyMetaType',
        metaId: 'MetaId123'
    );
    ```

6. Sign the molecule with the stored user secret:
    ```php
    $molecule->sign();
    ```

7. Make sure everything checks out by verifying the molecule:
    ```php
    try {
        $molecule->check();
        // If we're validating a V isotope transaction,
        // add the source wallet as a parameter
        $molecule->check($sourceWallet);
        echo "Molecule validation passed!\n";
    } catch (\Exception $e) {
        echo "Molecule check failed: " . $e->getMessage() . "\n";
        // Handle the error
    }
    ```

8. Broadcast the molecule to a Knish.IO node:
    ```php
    use WishKnish\KnishIO\Client\Mutation\MutationProposeMolecule;
    
    // Build our mutation object using the KnishIOClient wrapper
    $mutation = new MutationProposeMolecule($client, $molecule);

    // Send the mutation to the node and get a response
    $response = $client->executeQuery($mutation);
    ```

9. Inspect the response...
    ```php
    // For basic queries, we look at the data property:
    print_r($response->data());

    // For mutations, check if the molecule was accepted by the ledger:
    echo $response->success() ? "Success" : "Failed";

    // We can also check the reason for rejection
    echo $response->reason();

    // Some queries may also produce a payload, with additional data:
    print_r($response->payload());
    ```

   Payloads are provided by responses to the following queries:
    1. `QueryBalance` and `QueryContinuId` -> returns a `Wallet` instance
    2. `QueryWalletList` -> returns a list of `Wallet` instances
    3. `MutationProposeMolecule`, `MutationRequestAuthorization`, `MutationCreateIdentifier`, `MutationLinkIdentifier`, `MutationClaimShadowWallet`, `MutationCreateToken`, `MutationRequestTokens`, and `MutationTransferTokens` -> returns molecule metadata

## Network Freshness

The GraphQL transport (Guzzle) issues a fresh network request per query — there
is **no response caching** — so a long-lived client never serves a stale read of
ledger state. No fresh-read knob (e.g. a request policy) is required.

## Secret storage

Master secrets are stored at rest in the cross-SDK AES-256-GCM envelope (PBKDF2-HMAC-SHA256 ×100000, camelCase metadata; frozen in `sdks/shared-test-results/cross-platform-test-vectors.json`). Every SDK decrypts every other SDK's envelope.

| Provider | `providerType` | Custody (`hardwareBacked`) | Where the key lives | Recovery passphrase |
|---|---|---|---|---|
| `MemorySecretStorageProvider` | `memory` | Software (`false`) | Process memory | Optional |
| `AesGcmSecretStorageProvider` | `aes-gcm` | Software (`false`) | Any `StorageBackend` (`MemoryStorageBackend`, `FileStorageBackend` [0o600]) | Optional |

`hardwareBacked` is derived by the provider from the platform, never accepted from the caller; software providers always report `false`. A hardware provider refuses to store without a recovery passphrase unless `allowUnrecoverable` is set — the recovery envelope (`knishio:recovery:<bundleHash>`, `providerType: "aes-gcm"`) is *software* custody whose strength is bounded by that passphrase: enforce passphrase entropy or keep it on a second device.

Client integration: `KnishIOClient::setSecretStorage(SecretStorageProvider $storage, ?string $bundleHash)` attaches a provider and persists the secret there; the client still holds the cleartext in memory.

## Getting Help

Knish.IO is under active development, and our team is ready to assist with integration questions. The best way to seek help is to stop by our [Telegram Support Channel](https://t.me/wishknish). You can also [send us a contact request](https://knish.io/contact) via our website.