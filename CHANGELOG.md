# Changelog

All notable changes to the KnishIO Client PHP SDK are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).
Releases are published to Packagist (`wishknish/knishio-client-php`) via git tags.
Conventions for tags, commits, and these entries: `docs/SDK-RELEASE-CONVENTIONS.md`
in the KnishIOClientSDK monorepo.

Entries above `0.8.0` were backfilled on 2026-07-27 from the repository's own tag
and commit history rather than written at release time; where the history does
not substantiate a detail, the entry says so instead of guessing.

## [Unreleased]

### Added

- Validator key pin: the last `KnishIOClient` constructor parameter `$validatorKeyFingerprint`
  and `setValidatorKeyFingerprint()` (64 hex characters, the lowercase hex SHA-256 of the
  validator's raw ML-KEM public key, as the validator computes its `kem_fingerprint`). With a pin
  set, `setAuthToken` throws `CryptoException` for a key that is empty, not strict base64 or of
  another fingerprint, before the token or key is stored. Without it, any key is accepted as before.
- Recovery of a write whose reply was lost. Every signed molecule is sent with a recovery receipt (a
  digest in the GraphQL request's `extensions`; validators that do not know it ignore it).
  `UnknownOutcomeException` carries the molecular hash and a `Recovery\RecoveryHandle`, which can be
  stored with `toJson()`; `KnishIOClient::resolveOutcome()` answers `accepted`, `rejected`,
  `pending` or `unknown` without signing in or signing, and `resubmit()` sends the identical
  molecule once more. The recovery secret goes only over https, to a loopback host or inside an
  encrypted session. `MutationProposeMolecule::recoveryHandle()` gives the handle before sending.
  A handle read back after a restart protects its signing position like the original attempt did. When
  the session has expired or is gone, `resubmit()` signs in for that one request from a fresh `AUTH`
  wallet and drops that session afterwards. If the validator answers a write with 401, the client
  drops its session, and `resubmit()` signs in for itself.
- `Recovery\RecoveryHandle::of( $exception )` and `recoveryHandle()` on every SDK exception: the signed
  molecule the exception is about, or null when nothing was signed. A write the validator refused with
  HTTP 400, 401, 403, 404, 413 or 429 keeps its `InvalidResponseException`, and one that could not be
  sent (refused connection, missing encryption keys, failed check) keeps its error type; both carry
  the handle to `resubmit()`. The response of a rejected write has `recoveryHandle()` too, for a
  rejection with a temporary reason.

### Changed

- **A write can now throw `UnknownOutcomeException`.** A timeout, a dropped connection, HTTP 408 or
  5xx, an unreadable reply, a reply without this molecule's final status, or "Molecule with this hash
  already exists" is neither a success nor a rejection, and no longer surfaces as a Guzzle exception,
  a `JsonException` or a rejected response. A login falls back to a fresh `AUTH` wallet only when the
  ledger rejected the first attempt.
- **Within one PHP process, a signing position is used for one molecule only,** counted from the moment
  the SDK signs, also when the molecule is never sent, the validator refuses it or the ledger rejects
  it. All clients of the process share the record, which lasts until the process ends; other
  processes, workers and PHP-FPM requests do not see it (see the README). The client now remembers
  the position and throws `UnknownOutcomeException`, naming the earlier molecule and what became of
  it, instead of signing another molecule or a login there. The next write goes on as soon as the
  ledger reports a new ContinuID head, which it does after an accepted and normally also after a
  rejected molecule. After a refused request or a failed connection the head stays, so send the same
  molecule again with `resubmit()`. A failure before signing uses up nothing, and the client's own
  operations now check amounts, metadata and policies before they sign. A molecule you sign outside
  the client is known to it once you submit it there.
- Signing in with a secret that does not derive the wallet at the identity's ContinuID head throws
  `WalletSignatureException`, as writes already did, and sends nothing. It used to sign in from a
  fresh `AUTH` wallet, which gave a session that could not write. Heads made under OTS version 1 or
  2 are both recognized.
- Mutations are sent at most once: each one uses its own connection and a body that cannot be replayed.
  Queries keep their connection reuse. No request follows a redirect, also with a custom Guzzle
  handler, so tokens and signing positions are not taken from or sent to another host.
- A reply with an HTTP status outside 2xx is always an exception (`InvalidResponseException`, or
  `UnauthenticatedException` as before), whatever its body says. `getCode()` is the HTTP status.
- Token amounts accept `int|float|string` and must be whole numbers in the signed 64-bit range. A
  fraction, a float above 2^53 - 1, an out-of-range or negative amount throws
  `TransferAmountException` before any request; fractions were cut off before. A subclass that
  overrides one of these methods with `int $amount` must widen its parameter. `Atom::getValue()`
  returns an `int` for whole numbers.
- `requestAuthToken()` keeps the client's current cell when `$cellSlug` is omitted, also in calls such
  as `requestAuthToken( $secret, encrypt: true )`; pass `null` to sign in without a cell. Signing in
  to another cell drops the session of the previous one first. A subclass that overrides the method
  must accept `string|false|null $cellSlug = false`.

### Fixed

- Transfers, burns and buffer deposits and withdrawals from balances above 2^53 were refused as
  unbalanced: conservation is now checked exactly.
- A ContinuID reply with errors, a failure status, or a malformed or foreign wallet was taken for "no
  head" or for the head, and a molecule was signed on it. Only an explicit `null` without errors now
  starts a new chain. The same holds for a failed balance or token read before a write.
- After a molecule built by the caller, or one sent through another copy of the client, the next write
  signed from the client's remembered ContinuID position, which that molecule had already used up. The
  client now asks the ledger again. The same applies after `setSecret()` with another secret.
- A write whose reply was lost on a reused connection was sent a second time and then reported as
  rejected although it had been stored.
- A malformed molecule payload threw "must not be accessed before initialization". `payload()` now
  throws `InvalidResponseException` with the `JsonException` as its cause; `status()`, `success()` and
  `getMolecularHash()` stay readable.

## [1.9.0] — 2026-12-08

### Added

- ML-DSA-87 (FIPS 204) signatures and wallet keys, as a library-level primitive (not a ledger
  signature scheme): `Libraries\MlDsa87::publicKeyFromSeed`, `::sign` (hedged),
  `::signDeterministic` (the FIPS 204 deterministic variant) and `::verify`, each signing and
  verifying call taking an optional context string of at most 255 bytes
  (`MlDsa87::CONTEXT_MAX_BYTES`; longer contexts make signing throw `CryptoException` and verify
  return false). Pure ML-DSA; the private key is the 32-byte seed. Plus
  `Wallet::getMlDsaPublicKey()` and `Wallet::signMlDsa()` (experimental, hedged, empty context).
  The wallet seed is `generateSecret("KnishIO-ML-DSA-87|" . key, 64)`
  (`docs/ML_DSA_SPECIFICATION.md`). Runs on libkcore 0.3.0+ through FFI when the loaded library
  exports ML-DSA (the bundled 0.5.0 does), otherwise on the Node helper (new `mldsa-pubkey`,
  `mldsa-sign`, `mldsa-verify` commands with optional randomness and context,
  `@noble/post-quantum`). New `bin/mldsa-cli.php` for the cross-SDK ML-DSA matrix. Checked
  against the shared `tests/fixtures/mldsa-vectors.json` 1.1.0, including the context cases and
  the NIST ACVP key-generation and verification samples.

### Changed

- Bundled Knish.IO Crypto Core 0.5.0 (was 0.2.1); ML-DSA-87 runs in the bundled library. Its
  native libraries link OpenSSL 3.5.9 libcrypto statically (only `kcore_*` symbols are exported),
  so `kcore/` grows from about 1.1 MB to 18 MB, and it now also carries `LICENSE-mldsa-native` and
  `LICENSE-openssl.txt` (`scripts/kcore-pins.json`, `THIRD-PARTY-LICENSES.md`).

## [1.8.2] — 2026-11-17

### Upgrade notes

- Token units read from a reply sign their `metas` in JS key order and keep nested `{}` and
  `{"0":…}` as objects, which changes signed bytes for such units (see Fixed).
- `Molecule::toJSON()` omits `cellSlugOrigin` for a molecule read from JSON without it and keeps a
  known `version` (see Fixed).
- `Strings::charsetBaseConvert()` returns the string `'0'` for zero; its return type is
  `bool|string` (see Fixed).

### Fixed

- `QueryMetaType` selects by default what JS `QueryMetaType` selects (`metaType`, `instanceCount`,
  `instances` with `metas(latest:$latest)`, `paginatorInfo`). It asked for fields the validator's
  `MetaType` type does not have (`instances.atoms`, `instances.molecules`, top-level `metas`,
  `createdAt`), so a query with the default field set failed against it.
- `Molecule::toJSON()` keeps the molecule's `version` when the SDK knows it, as JS `toJSON` does; it
  was always dropped, so a molecule rebuilt from that JSON lost its Version 4 atom hashing.
- `Molecule` keeps the cell slug it was created with as `cellSlugOrigin`, as JS does: `toJSON()`
  emits it directly before `version` (it was always dropped) and `fromJSON()` reads it back.
- `Molecule::toJSON()` omits `cellSlugOrigin` for a molecule read by `fromJSON()` from input
  without the key, as JS does; it wrote `null`. A constructed molecule and an explicit `null` still
  write the key, `null` included, as JS does.
- Token units read from a balance or wallet reply sign their `metas` as JS does: keys that are
  array indexes come first in ascending order, then the others in document order, at every depth;
  empty objects and objects keyed `"0"` stay objects (they became lists); `metas` served as a
  JSON list stay a list. Invalid `metas` JSON still throws `JsonException`. Metas without such
  keys sign unchanged. Number text is still PHP's (`1.0` stays `1.0`; JS writes `1`).
- `TokenUnit::createFromDB()` reads back what `toData()` writes (metas as an object; it threw
  `TokenUnitFormatException`), and `toGraphQLResponse()` writes `metas` as JS
  `JSON.stringify(metas)` does: JS key order, `{}` for empty metas and objects keyed `"0"` kept as
  objects (it wrote `[]` and lists).
- The JS object-order helper behind `PolicyMeta::toJson()` is now `Libraries\JsJson`
  (`object()`, recursive `value()`); policy output is unchanged.
- `Strings::charsetBaseConvert()` returns the string `'0'` for a zero or empty value, as JS does; it
  returned int `0`, so `Atom::hashAtoms()` in base17 gave `null` for an all-zero digest instead of
  64 `'0'` characters. Its return type is now `bool|string`.

## [1.8.1] — 2026-11-13

### Upgrade notes

- Signed bytes change for a wallet whose `tradeRates` is a map (no longer signed, as in JS) and for
  `{key, value}` metas with non-string values (now strings, as in JS); float meta values are written
  in JS's shortest round-trip form, e.g. `0.30000000000000004` instead of `0.3` (see Fixed).
- `CheckMolecule` accepts three-atom transfers whose values are all zero, as JS does (see Fixed).

### Fixed

- `QueryMetaType`, `QueryMeta`, `QueryWalletBundle`, `QueryMoleculeList` and `QueryAtom` spelled
  GraphQL list types with spaces inside the brackets (`[ String! ]`). The Rust validator's parser
  rejects that ("expected type_") although GraphQL allows it, so these queries failed against it.
  They are now spelled `[String!]`.
- `KnishIOClient::createMolecule()` passes the client's server SDK version to the `Molecule`, as JS
  does. A client created with `serverSdkVersion: 4` built molecules without a version, so their atoms
  hashed the legacy atom list instead of the Version 4 view. The default (3) is unchanged.
- `Molecule::fromJSON()` keeps the molecule's `version` (a version the SDK knows), as JS does, so
  atoms added to a deserialized Version 4 molecule carry version `4`. It was dropped.
- `AtomMeta::setAtomWallet()` adds the wallet's `tradeRates` meta only when `tradeRates` is a list,
  as JS does (its `{ slug: amount }` map has no `length`). A map such as `['OTHER' => 0.5]`, as
  `depositBufferToken()` callers passed, was JSON-encoded into the signed meta, so signed bytes
  differed from every other SDK; they change for such wallets. The README's `depositBufferToken()`
  example now passes the list form `[['tokenSlug' => …, 'amount' => …]]`.
- `CheckMolecule::isotopeVB()` no longer rejects a 3+ atom V transfer whose first atom is zero or
  positive with `TransferMalformedException`. JS applies no such check: a zero-value transfer
  `[0, 0, 0]` verifies, and `[10, 0, 0]` is rejected by conservation with
  `TransferUnbalancedException`.
- `Meta::normalize()` stringifies the values of pre-structured `{key, value}` entries as it already
  did for `key => value` maps, and as JS `Meta.normalizeMeta` does: booleans become
  `"true"`/`"false"`, numbers their JS decimal form, arrays and objects compact JSON; `null` stays
  `null` and their keys become strings. Such entries kept PHP booleans and numbers, which hashed
  `true` as `"1"`, changed the Version 4 view and sent non-string values to the GraphQL
  `MetaItemInput.value: String` field. Float values in `key => value` maps now take the shortest
  round-trip form (PHP's `(string)` cast used 14 significant digits), and integral floats above 2^53
  are written as JS writes them (`123456789012345680000`, not the exact binary value); the served
  metas `CheckMolecule` verifies use the same rule. Signed bytes change for such metas.

## [1.8.0] — 2026-11-12

### Upgrade notes

- `CheckMolecule` reads V, B and F values as numbers and R-isotope rules use the JS form (see
  Fixed).
- `Wallet::encryptMessage()`/`decryptMessage()` are the post-quantum ML-KEM + AES-256-GCM envelope
  (see Security).
- `HttpClient` verifies the server's TLS certificate by default (see Security).

### Added

- `tests/KcoreParityVectorsTest.php`: 16 full signed molecules (metadata, value transfer, token
  creation, wallet creation; OTS v1 and v2; unique and colliding `createdAt`) from the shared
  `kcore-parity-vectors.json`, vendored to `tests/fixtures/`. Each must verify (molecular hash and
  OTS) and re-sign to the same molecular hash and `otsFragment`s byte for byte. CI's existing
  `KNISHIO_KCORE=require` and `KNISHIO_KCORE=off` phpunit runs both run it, so the native and pure
  backends are each held to the same bytes. A missing fixture fails the test.

### Changed

- The bundled libkcore (`kcore/<target>/`) is KnishIO-Crypto-Core 0.2.1 (was 0.2.0;
  `scripts/kcore-pins.json`), which zeroes ML-KEM secrets, WOTS+ chain preimages and Keccak state on
  the stack before each call returns. Outputs and the ABI are unchanged.

### Fixed

- `CheckMolecule` verifies as JS `CheckMolecule` does. V, B and F values are read as numbers
  (`Atom::getValue()` now returns `float` and throws `TransferMalformedException` for a non-numeric
  value) and conservation is an exact zero sum: an unbalanced fractional transfer such as
  `[-0.5, +0.9]` was truncated to `0 + 0` and accepted. New `isotopeP` (USER token, `peerHost`) and
  `isotopeA` (USER token, `metaType`, `metaId`, `action`) checks; `isotopeM` validates `readPolicy`
  and `writePolicy` (each named key must exist in the meta and list only bundle hashes, `all` or
  `self`; new `PolicyInvalidException`). A 2 V + 1 F fusion molecule now takes the general V rules
  instead of the 2-atom transfer rule, which rejected it as unbalanced.
- `CheckMolecule::isotopeVB()` without a sender wallet no longer throws `TransferWalletException`
  when the last V atom is non-zero. That atom is a transfer's remainder, so ordinary balanced
  transfers checked without a wallet were rejected; the validator does not apply the rule, and the
  JS SDK has dropped it too. Conservation is still enforced.
- R-isotope rules use the JS form: the `rule` meta is a JSON list of
  `{condition: [{key, value, comparison}], callback: [{action, …}]}`, validated as JS
  `Rule.toObject()` does (new `Libraries\Rule`, `RuleArgumentException`). `Molecule::createRule()`
  and `KnishIOClient::createRule()` take that list as `$rule` and store it as JS serializes it;
  the old `conditions`/`callback`/`rule` meta keys are no longer accepted. This changes the signed
  bytes of R atoms built by `createRule()`.
- `Molecule` kept no version: its constructor called `clear()`, which set `version` to `null`, so a
  molecule created with `version: '4'` gave its atoms no version and hashed the legacy atom list
  instead of the Version 4 view (wrong molecular hash and signature). `clear()` no longer resets the
  version, and the constructor keeps only a version the SDK knows (`Versions`), as JS does. Signed
  bytes change for molecules created with a version.
- Hashed metas match JS byte for byte. Policy JSON (`PolicyMeta::toJson()`) writes empty
  `read`/`write` maps as `{}` (was `[]`), orders integer keys first as JS objects do, and no longer
  escapes `/` or non-ASCII characters; `AtomMeta::addPolicy()` passes the meta entry indices
  (`"0"`, `"1"`, …) as JS `Object.keys()` of its normalized meta array does, instead of the key names;
  `PolicyMeta::fillDefault()` no longer raises "Undefined array key" warnings. Boolean meta values
  become `"true"`/`"false"` (were hashed as `"1"`/`""`). `tradeRates`, peer `cellSlugs`, requested
  `tokenUnits` and array meta values are JSON-encoded without escaped slashes or unicode. Signed
  bytes change for every policy, boolean meta and such JSON value; the JS reference never produced the old bytes.
- `AuthToken::getExpireInterval()` returns the milliseconds until expiry as an `int`, as JS does. It
  divided the string from `microtime()` by 1000 (a warning, and a value near `expiresAt * 1000`), so
  `isExpired()` was `false` for an expired token.
- A client set up with `setSecretStorage()` and no `setSecret()` works: `getSecret()` resolves the
  secret through the storage provider (without caching it), so `getSourceWallet()`, `createMolecule()`
  and the token and wallet operations no longer throw `UnauthenticatedException`, and
  `requestAuthToken( null )` logs in with the stored secret instead of as a guest, as JS does.

### Security

- `Wallet::encryptMessage()`/`decryptMessage()` are the post-quantum ML-KEM + AES-256-GCM envelope
  `{ cipherText, encryptedMessage }` of JS `Wallet.encryptMessage()`/`decryptMessage()` (they now call
  `encryptMessageML()`/`decryptMessageML()`). They passed the wallet's ML-KEM `pubkey` to classical
  NaCl `crypto_box_seal`, which always threw `SodiumException`. Upgrade note: `encryptMessage()` takes
  one recipient key (it was variadic and returned a map keyed by `Soda::shortHash()`), and
  `decryptMessage()` takes the envelope; `encryptBinary()`/`decryptBinary()` follow (use
  `encryptMessageMLMulti()` for several recipients). `encryptMessageML()`, `decryptMessageML()`,
  `encryptBinaryML()` and `decryptBinaryML()` rethrow `KcoreUnavailableException`, so
  `KNISHIO_KCORE=require` without a loadable libkcore fails loudly instead of returning `null` or a
  generic `CryptoException`.

- `HttpClient` verifies the server's TLS certificate by default (Guzzle `verify` was `false`). The stored
  configuration is now the merged one, so a caller's `verify => false` reaches every request, and
  `HttpClient::verifiesTls()` reports the setting. `KnishIOClient` takes a new last parameter,
  `$insecureTls = false`, that skips verification for the HTTP client it creates. Upgrade note: a client
  talking to a node with a self-signed certificate needs `new KnishIOClient( $uri, insecureTls: true )`.

## [1.7.0] — 2026-10-30

### Added

- Native crypto through the bundled KnishIO Crypto Core 0.2.0 (`kcore/<target>/`: linux x64/arm64
  glibc and musl, macOS universal, Windows x64), loaded through `ext-ffi` by the new
  `Libraries\Kcore`. SHAKE256, the WOTS+ signature chains, wallet addresses (OTS v1 and v2) and
  ML-KEM-1024/768 run in-process: an OTS v2 wallet derives in about 0.16 ms instead of about 47 ms,
  and an ML-KEM encapsulation takes about 0.01 ms (macOS arm64). Results are identical with and
  without it. `KNISHIO_KCORE=auto|off|require` selects the backend (`require` throws the new
  `KcoreUnavailableException` when the library cannot be loaded); `KNISHIO_KCORE_LIB` overrides the
  path. `ext-ffi` is suggested, not required, and php-fpm needs `ffi.enable=true`.
- `PostQuantumCrypto::backend()` reports `kcore` or `noble-bridge-persistent`.

### Changed

- Without the library, ML-KEM runs in one persistent Node.js helper per PHP process
  (`bin/noble-mlkem-bridge.js serve`, newline-delimited JSON over its stdin/stdout) instead of a new
  `node` process per operation: about 0.6 ms per encapsulation instead of about 25 ms. A helper that
  dies is replaced on the next call; one that does not answer within 30 s is killed and the call
  throws. The bridge script's one-shot command line (`keygen`/`encaps`/`decaps` arguments) is gone.
- `PostQuantumCrypto::getStatus()` returns `['backend', 'kcoreLibrary', 'nodeHelper']`, the last
  being the former `NobleMLKEMBridge::getStatus()` array; `PostQuantumCrypto::isAvailable()` is true
  when either backend is usable.

### Security

- ML-KEM secrets no longer appear on a process command line. Up to 1.6.1 every ML-KEM operation ran
  `node bin/noble-mlkem-bridge.js <command> <arguments>`, so the keygen seed and, for `decaps`, the
  ML-KEM secret key were readable by any local user through `ps` or `/proc/<pid>/cmdline` while
  the call ran. They now travel only over the helper's stdin, and with the bundled libkcore they
  never leave the PHP process.

## [1.6.1] — 2026-10-27

### Added

- CI generates a CycloneDX SBOM of the runtime Composer graph and the Node ML-KEM bridge
  (`.github/scripts/sbom.sh`) and scans it with OSV on every push and weekly. Each GitHub Release attaches it
  as `knishio-client-php-<version>.cdx.json`.

### Fixed

- Encrypted transport treats an empty validator public key like a missing one: `Cipher::getPubkey()` throws
  `CodeException('Server public key missing.')` and the request is not sent. Before, an empty key reached
  encryption and failed with a `CryptoException` about a 0-byte recipient key.

## [1.6.0] — 2026-10-21

### Changed

- `KnishIOClient` defaults to OTS version 2 and ML-KEM-1024. It creates keys and signs at OTS version 2 (was
  1); ML-KEM-1024 stays the post-quantum transport parameter set, as it has been by default since 1.0.0
  (ML-KEM-768 remains the opt-in step-back). An identity a version-2 client signs for moves to version 2 and
  stays there, so the client needs a validator that accepts version 2 (0.8.0 or later). Pass
  `$otsVersion = 1` to keep version 1. Standalone `Wallet` construction still defaults to version 1.

## [1.5.0] — 2026-10-16

### Added

- `CheckMolecule::verifyFromServerData( $data )` verifies a molecule exactly as a validator's GraphQL API
  serves it: RFC 3339 timestamps, `metasJson`, atoms carrying any version, and molecules served without
  their atom versions. It returns `molecularHash`, `verified` and `error`, and never throws. Also
  `CheckMolecule::fromServerData( $data )` and `CheckMolecule::toSignedTimestamp( $value )`.
- `Atom::version4ViewJson( $atoms )`: the exact JSON string a versioned molecule's hash absorbs.

### Fixed

- Versioned atom hashing encodes `/`, non-ASCII characters and U+2028/U+2029 the same way as the other SDKs.
- An atom with any version (not only `"4"`) hashes on the versioned path, as in the other SDKs, when every
  atom of the molecule carries one.
- `Molecule::fromJSON()` keeps each atom's `version`.
- `Molecule::fromJSON()` accepts molecule data without `createdAt` (it raised a `TypeError`); the molecule
  keeps its own default timestamp, as atoms without `createdAt` already did.

## [1.4.0] — 2026-10-13

### Added

- Opt-in OTS v2 keys: `Wallet::generateKey( $secret, $token, $position, $otsVersion = 1 )`, a trailing
  `$otsVersion` argument on the `Wallet` constructor and `Wallet::create()`, and
  `Wallet::$otsVersion` (1 = 2048-hex key, 16 chains; 2 = 8192-hex key, 64 chains). Any other version
  throws `CryptoException`.
- `Molecule::signingOtsVersion()`: the source wallet's OTS version, or 1 without a source wallet.
- `Molecule::successorOtsVersion()` and a `$minOtsVersion` constructor argument (default 1): the remainder,
  ContinuID and deposit-buffer wallets a molecule creates take the higher of its signing version and
  `$minOtsVersion`.
- `Wallet::createRemainder( $secret, $minOtsVersion = 1 )`: the remainder takes the higher of the wallet's
  version and `$minOtsVersion`.
- `Crypto::isSignableHash()`: true for exactly 64 base-17 symbols (`0-9`, `a-g`).
- **Client-level OTS version.** A trailing `$otsVersion` argument (1 default, or 2) on the `KnishIOClient`
  constructor and `initialize()`, `getOtsVersion()` and `setOtsVersion()`. Keys the client creates from its
  secret (the first source wallet, AUTH and guest wallets, `createWallet()`, token and claim wallets) use it.
- `Wallet::detectOtsVersion( $secret, $token, $position, $address, $preferred = 1 )`: the OTS version whose
  derived address equals `$address`, or `null`. `$wallet->setOtsVersion()` for a wallet that holds no key;
  a keyed wallet throws `CryptoException` when asked to change version.
- `AuthToken` snapshots carry `wallet.otsVersion`; a snapshot without it restores at 1.
- `MutationClaimShadowWallet::fillMolecule()` takes a trailing `$otsVersion` (default 1).

### Changed

- `CheckMolecule::ots()` verifies v1 and v2 signatures (2048/8192 hex, or strict base64 of either).
- A molecular hash that is not exactly 64 base-17 symbols is refused with
  `MoleculeSignatureMalformedException`, both by `CheckMolecule::ots()` and by `Molecule::sign()`.
- `Molecule::sign()` derives its key at `signingOtsVersion()`; the remainder, ContinuID and deposit-buffer
  wallets a molecule creates use `successorOtsVersion()`. `KnishIOClient::createMolecule()` creates its
  default remainder at the higher of the source wallet's and the client's OTS version.
- A client set to OTS version 2 creates the ContinuID head, token remainders and deposit buffer of every
  molecule it signs at version 2, so an identity created at version 1 moves to version 2 on its next
  sign-in or molecule. A client at version 1 keeps a version 2 identity at version 2.
- `ResponseWalletList::toClientWallet()` and `getWallets( $secret )` key each wallet at the OTS version its
  address was derived at, and return it without a key when neither version derives that address.
- `Wallet::generateKey()` throws `CryptoException` for an empty secret or position.
- Wallets the ledger returns for this client (the ContinuID head in `getSourceWallet()` and the login
  pointer, `querySourceWallet()`, and the balance wallets `replenishToken()` and `fuseToken()` sign from)
  are used at the OTS version their address was derived at. `getSourceWallet()`, `querySourceWallet()` and
  those balance wallets throw `WalletSignatureException` when neither version derives the address; the
  login pointer falls back to an AUTH wallet as before.

### Fixed

- `ResponseMolecule::status()` reports `rejected` and `reason()` the default message when the server
  returns them as null; `getMolecularHash()` throws `InvalidResponseException` when the response has no
  molecular hash.

## [1.3.2] — 2026-09-29

### Fixed

- createToken sends tokenUnits as [id, name, metas] triples (a bare id becomes [id, id, {}]), the
  form every other unit operation already uses; pinned by the create_token_units vector.

## [1.3.1] — 2026-09-28

### Fixed

- `KnishIOClient::replenishToken()` builds the replenish molecule validator 0.6.0 accepts: a `C`
  atom signed by the USER wallet (meta `action` = `add`, then the credited wallet's `address`,
  `position`, `pubkey`, its `batchId` when it has one, and the new `tokenUnits` for stackable
  tokens) plus the ContinuID atom. The credited wallet is the identity's wallet for the token
  (`queryBalance`), or a new one. It used to build `V(+amount) + V(+balance+amount)`, which
  `CheckMolecule` rejects, so no replenish was ever sent. `Molecule::replenishToken()` now takes the
  credited wallet first. A stackable or non-fungible token without units is refused with
  `StackableUnitAmountException`.
- `KnishIOClient::fuseToken()` builds the stackable fusion molecule of validator 0.6.0:
  `V(-B)` with the fused units, a burn `V(+(M-1))` to the all-zeros bundle with all fused units
  but the last, `F(+1)` carrying the new unit (its `fusedTokenUnits` meta lists every fused unit),
  and the remainder `V(+(B-M))` with the kept units. It used to send an unconserved
  `V(-n) F(+1) V(B-n)`. Fusing fewer than two units, or a new unit id the source already holds,
  is refused with `TransferBalanceException`. When the source has a batch ID the burn and the
  recipient each get a fresh one. `$newTokenUnit` may also be a plain id. `Molecule::fuseToken()`
  takes the recipient wallet, the new unit and the fused ids.
- `CheckMolecule::isotopeF()` (new) checks F atoms as the JS SDK does: metaType `walletBundle`, a
  metaId, a non-negative value, and V+F values that sum to zero. `isotopeVB()` leaves V-only
  conservation to it when F atoms are present.
- `KnishIOClient::withdrawBufferToken()` credits the buffer remainder to a fresh position of the
  buffer wallet. It used to credit it at the signing position, whose one-time key the withdrawal
  consumes; validator 0.6.1 rejects that with "Value may not be credited to a consumed signing
  position".
- `KnishIOClient::claimShadowWallet()` without a batch ID claims the first shadow wallet
  `queryWallets()` lists for the token, as the JS SDK does, and throws `WalletShadowException`
  when there is none. It used to send no batch ID, which the validator rejects with "Shadow wallet
  claim requires batch_id".
- `QueryToken` declares `$slugs` as `[String!]`. The validator's GraphQL parser rejects the
  previous `[ String! ]`, so every token query failed, including `requestTokens()`.
- `tokenUnits` metas are encoded as the JS SDK encodes them: an empty unit metas object is `{}`
  rather than `[]`, and slashes and non-ASCII characters are not escaped.

Pinned by `tests/PatentVectorValidationTest.php` (vectors `token_replenish`,
`stackable_fusion_conservation`, `buffer_withdraw_fresh_remainder`),
`tests/ClaimShadowWalletTest.php` and `tests/PreSubmitCheckTest.php`.

## [1.3.0] — 2026-09-26

### Changed

- **Breaking:** `KnishIOClient::withdrawBufferToken()` no longer takes a `$signingWallet`
  argument, and `MutationWithdrawBufferToken::fillMolecule()` and `Molecule::initWithdrawBuffer()`
  take only the recipients. `AtomMeta::setSigningWallet()` and `AtomMeta::getSigningWallet()` are
  removed. Code that calls those methods, or passes `signingWallet:` as a named argument, now
  fails with `Error`. PHP ignores an extra positional argument, so code passing the signing wallet
  positionally still runs but no longer adds the meta; remove the argument. The `signingWallet`
  meta was always rejected by validator 0.5.0 and later, so such a withdrawal could never succeed.
  Withdrawals without it build and sign the same molecule as before.

### Fixed

- A returning user's login (`requestProfileAuthToken`, which `requestAuthToken` calls when it has a
  secret) is now signed from the ContinuID pointer (`queryContinuId($bundle, 'USER')`) with the
  USER wallet registered there, so validator 0.5.0 and later issue a proven token and the user keeps
  read and subscription access to permissioned and private cells. It used to sign every login from
  a fresh AUTH wallet at a random position, which 0.5.0 records as unproven and treats as a guest
  for those cells. The first login of an identity is unchanged. A rejected pointer-signed login
  falls back once to the previous unproven AUTH-wallet login, so one login sends at most two
  authorization molecules. To allow this, `CheckMolecule::isotopeU()` accepts a `U` atom whose token
  is `USER` as well as `AUTH`, and `AuthToken::getSnapshot()` records the bound wallet's token as
  `wallet.token`, which `AuthToken::restore()` uses (a snapshot without it restores an AUTH
  wallet, as before). Pinned by `tests/AuthContinuIdSourceWalletTest.php`.
- `ResponseMolecule::init()` (`src/Response/ResponseMolecule.php`) no longer passes a rejected
  molecule's `payload: null` to `json_decode()`, which PHP 8.1 and later report as deprecated;
  `payload()` returns `null` for it. It also used to leave `payload` uninitialised after the
  failed decode, so `payload()` threw an `Error` on a rejected response. Pinned by
  `tests/ResponseMoleculeTest.php`.

### Security

- `CheckMolecule::ots()` (`src/Libraries/CheckMolecule.php`) now compares the address recovered
  from the OTS signature only against the first atom's `walletAddress`. It used to replace that
  address with the one named in the first atom's `signingWallet` meta, so a molecule claiming one
  wallet's address but signed by another wallet's key verified as valid and was attributed to the
  claimed wallet. Offline verifiers that rely on `check()`, such as knishproof, reported such a
  forgery as valid. `Molecule::sign()` no longer reads the meta either: it always signs with the
  key for the first atom's token and position. Pinned by `tests/SigningWalletForgeryTest.php`,
  which loads a forged molecule built by the JS SDK 1.2.1
  (`tests/fixtures/signing-wallet-forgery.json`) and expects `MoleculeSignatureMismatchException`.

## [1.2.1] — 2026-09-25

### Fixed

- `CheckMolecule::verify()` (`src/Libraries/CheckMolecule.php`) now calls `continuId()` directly
  after `ots()`, as the JS reference's `CheckMolecule.verify` does: a molecule whose first atom
  spends the `USER` token must carry a ContinuID `I` atom, or `verify()` throws
  `MoleculeAtomsMissingException('Missing atom ContinuID')`. `continuId()` existed but was never
  called, so such a molecule verified. Pinned by `tests/CheckMoleculeContinuIdTest.php`.
- `CheckMolecule::isotopeVB()` now rejects a 2-atom V molecule whose two values do not sum to zero
  (`TransferUnbalancedException`), as the JS reference does (`CheckMolecule.js`); `-1000 / +500`
  used to verify. `Molecule::replenishToken()` builds exactly such a molecule
  (`V(+amount) + V(+balance+amount)`), so `KnishIOClient::replenishToken()` now fails client-side,
  as the JS SDK's does. The validator already rejected it: a pure-V molecule needs at least 3 V
  atoms summing to zero. Pinned by `tests/CheckMoleculeIsotopeVTest.php`.
- After a profile authorization (`requestProfileAuthToken`, which `requestAuthToken` calls when it
  has a secret), the next molecule is signed from the ContinuID position the validator reports
  (`queryContinuId`) instead of from the auth molecule's cached USER remainder wallet. From
  validator 0.5.0 an unproven re-authorization (every login of an identity after its first) no
  longer creates a wallet at its I-atom position or moves the ContinuID pointer there, so the first
  molecule after such a login was rejected with `Wallet not found: bundle=…, position=…`. Querying
  the pointer is correct against earlier validators too. Pinned by
  `tests/AuthContinuIdSourceWalletTest.php`.

### Notes

- Needed against validator 0.5.0 and later, which testnet.knish.io has run since 2026-09-24:
  earlier releases are rejected with `Wallet not found` on the first molecule after the second
  and later logins of an identity.
- Composer does not install the ML-KEM bridge's Node modules. Run
  `(cd vendor/wishknish/knishio-client-php && npm ci --omit=dev)` once after installing or
  updating the package; without it every ML-KEM operation, including building the wallet an
  authorization signs with, throws `@noble/post-quantum not installed`. The same was true of
  1.2.0. The README now documents the step and the Node.js 20.19 floor it needs.

## [1.2.0] — 2026-09-20

### Fixed

- `array_has()` (`src/Helpers/helpers.php`) no longer raises
  `TypeError: array_key_exists(): Argument #2 ($array) must be of type array, null given` when a
  dotted key descends into a null segment. A GraphQL error response is
  `{"data": null, "errors": [...]}`, so **every** server error reached the caller as that
  TypeError instead of `InvalidResponseException` carrying the errors. Found by the first live
  run of the encrypted-transport refusal case against `testnet.knish.io`; pinned offline by
  `KnishIOClientTest::testErrorResponseWithNullDataSurfacesServerError`.

### Notes

- Both live CipherHash cases (`tests/CipherHashLiveTest.php`) passed against `testnet.knish.io`
  on 2026-09-20 at ML-KEM-1024 and ML-KEM-768, including the validator refusing a plaintext query
  from an `encrypt: true` session.

## [1.1.0] — 2026-09-12

### Added

- Hardware-compatible envelope encryption secret storage layer (`WishKnish\KnishIO\Client\Storage`), implementing the cross-SDK PBKDF2-HMAC-SHA256 × 100,000 → AES-256-GCM envelope specification.
- `WishKnish\KnishIO\Client\Storage\SecretStorageException` with `notFound`, `decryptionFailed`, and `unavailable` factories.
- `StorageBackend` interface with `MemoryStorageBackend` and `FileStorageBackend` (atomic tempfile + rename, 0600 permissions) implementations.
- `SecretStorageMetadata` and `EncryptedSecretPayload` supporting camelCase JSON serialization and omitting unset `label`.
- `SecretStorageProvider` contract and `AesGcmSecretStorageProvider` envelope provider with standard padded Base64 and appended 16-byte GCM authentication tag.
- `MemorySecretStorageProvider` for headless/in-memory environments and tests.
- `SecureMemory` class and `zeroize` helper using `sodium_memzero` for secure buffer zeroization and timing-safe comparisons.
- `KnishIOClient` integration: `secretStorage` constructor option, `setSecretStorage()`, `getSecretStorage()`, `retrieveSecret()`, auto-syncing `setSecret()`, and just-in-time secret unwrap in `createMolecule()`.
- Recovery envelope support across secret storage providers (`SecretStorageProvider::RECOVERY_KEY_PREFIX = 'knishio:recovery:'`):
  - `StorageOptions` extended with `$recoveryPassphrase` and `$allowUnrecoverable`.
  - Secondary recovery envelope generation in `AesGcmSecretStorageProvider` and `MemorySecretStorageProvider` when `recoveryPassphrase` is supplied to `storeSecret`.
  - `recoverSecret()` method to restore and re-enroll secrets from their recovery envelopes.
  - Dual-key cleanup in `deleteSecret()` removing both primary and recovery storage records.
  - Exclusion of recovery records from `listSecrets()`.

## [1.0.0] — 2026-09-10

### Added

- A wallet now decrypts records addressed to its own ML-KEM-768 identity even when it is
  configured at ML-KEM-1024, by deriving that identity on demand from the same wallet key.
  The 64-byte ML-KEM seed is parameter-set-independent, so `Wallet::decryptMessageML()` and
  `Wallet::decryptBinaryML()` now dispatch on the decoded ciphertext's length and decapsulate
  with the matching identity; the derived private key lives only for that call and is never
  cached on the wallet. `Wallet::decryptMyMessageML()` correspondingly tries both identities'
  hash shares when looking up the `CipherHash` map, so an envelope a pre-bump peer addressed to
  `hashShare(our_768_pubkey)` is found. Reading pre-bump ML-KEM-768 records therefore needs no
  configuration change.
- `Wallet::mlKemParameterSetFromPubkey()` recovers a parameter set from a serialized public
  key's raw length (1568 bytes → ML-KEM-1024, 1184 → ML-KEM-768; FIPS 203 makes them disjoint).

### Changed

- **Breaking:** ML-KEM-1024 is the default post-quantum parameter set. `Wallet::__construct()`
  and `Wallet::create()` take an `$mlKemParameterSet` argument (`1024` default, `768`
  step-back), and `KnishIOClient` threads it through; an unsupported value throws
  `CryptoException`.
- Encapsulation is strict and stays strict: encrypting to a recipient key whose length does not
  match this wallet's configured parameter set throws `CryptoException` rather than silently
  downgrading. The advertised public key remains single-set — the configured set's key, in
  `Wallet::$pubkey`, in the signed U-atom `walletPubkey` meta, and at auth. Inbound is
  permissive, outbound is strict, deliberately: reading a 768 record you own downgrades
  nothing, but encapsulating at 768 would.

### Removed

- `Libraries\OpenSSLMLKEM` — dead, uncalled code, deleted rather than ported to two parameter
  sets.
- The `*ML768` method family. `encryptMessageML768`/`decryptMessageML768`,
  `encryptMessageML768Multi`/`decryptMessageML768Multi`, `encryptStringML768`/
  `decryptMyMessageML768` and `decryptBinaryML768` are now `encryptMessageML`/
  `decryptMessageML`, `encryptMessageMLMulti`/`decryptMessageMLMulti`, `encryptStringML`/
  `decryptMyMessageML` and `decryptBinaryML`. No aliases are retained: the methods are
  parameter-set-agnostic, so a `768` in their names would have been wrong from 1.0.0 onward.

### Fixed

- The auth-token session snapshot now records the wallet's ML-KEM parameter set
  (`wallet.mlKemParameterSet`) and `AuthToken::restore()` honours it, resolving in three tiers:
  an explicit snapshot field, else the stored validator key's decoded length, else ML-KEM-768.
  A session persisted by an 0.9.x build restores as ML-KEM-768 instead of silently becoming
  ML-KEM-1024 with a public key the validator never recorded for that token — which also made
  outbound encryption throw, because the stored validator key is 1184 bytes.
- The strict encapsulation length guard now applies at **every** encapsulation entry point.
  `Wallet::encryptBinaryML()` called `PostQuantumCrypto::encapsulate()` directly with no length
  check, so a wrong-length recipient key reached the Noble bridge and surfaced as a wrapped
  bridge error instead of the actionable parameter-set message. Both entry points now share one
  guard, and its message is unchanged.
- Doc comments and `{@see}` links that named methods removed in the rename
  (`encryptMessageML768()`, `decryptMessageML768()`, `encryptMessageML768Multi()`,
  `encryptStringML768`, `decryptMyMessageML768`) now point at the surviving names.

### Notes

- `0.9.4`–`0.9.9` were never published. The ML-KEM-1024 cutover is a breaking API change and
  takes the 1.0.0 line, which also states that this SDK's client surface is stable.
- Nothing on the wire changed and no hashed bytes changed. The parameter set is recoverable
  from FIPS 203's disjoint key/ciphertext lengths, so no migration is required — proven by a
  frozen pre-bump ML-KEM-768 auth molecule (`vectors.legacyMlkem768AuthMolecule`) that this
  release validates from a default ML-KEM-1024 build.

## [0.9.3] — 2026-08-05

### Changed

- Test suite modernization: `@dataProvider` annotations migrated to
  `#[DataProvider]` attributes; no-op `curl_close()` and
  `ReflectionMethod::setAccessible()` calls removed.

### Added

- Classical NaCl cross-platform parity vectors asserted in the test suite.

### Changed — cross-SDK gauntlet reporting integrity

- The self-test now publishes cross-validation **coverage**, not just a verdict:
  `crossValidation.{ran,targetsExpected,targetsValidated}` and `runId` sit alongside
  `crossSdkCompatible` in the results file. The boolean alone could not distinguish
  "validated every peer, all passed" from "validated nothing and so found no failures".
- `crossSdkCompatible` now defaults to **false** and must be earned. It was `true`, so every early return out of cross-validation published a pass.
- Cross-validation **fails** instead of reporting "compatible" when the shared results
  directory is missing or holds no peer results. Absence of evidence is not evidence of
  compatibility.
- Round 1 no longer asserts a cross-SDK verdict it cannot have; it records that no
  cross-validation ran.
- A coverage floor is required before a pass: every expected peer must have been validated,
  in addition to no individual check having failed.
- Each peer is now checked for all 7 required molecule types. The validation loop iterates
  the molecule keys that are **present**, so an omitted molecule was indistinguishable from
  a validated one.
- Peer results are matched with `*-results.json`. `str_ends_with($f, '.json')` also
  matched the canonical vector **masters** living in that directory and fed them into the
  peer loop as though they were SDK results.

Contract for these fields: `sdks/canonical-test-keys.json` in the KnishIOClientSDK
monorepo. Audit: `docs/audits/REPORTING-INTEGRITY-2026-08-05.md`.

## [0.9.2] — 2026-07-12

Coordinated dependency-security release across all 8 SDKs. Release record:
`docs/sdk-release-0.9.2-execution-2026-07-12.md` (monorepo).

### Security

- The SHA3 sponge is now **vendored** at `src/Libraries/Crypto/SHA3/`, removing
  the unpinned `desktopd/SHA3` dev-master VCS dependency. Installation is plain
  Packagist resolution with no post-install hook, and the vendored sponge
  reproduces the canonical cross-SDK vector.
- 9 dependency advisories cleared, including floor raises for `guzzle`, `psr7`,
  and `webonyx/graphql-php`.

### Added

- `composer audit` gate in CI.

### Changed

- PHPUnit upgraded to 11.

### Notes

- `0.9.1` was staged in `composer.json` on 2026-06-30 (a clear error when a node
  advertises a non-ML-KEM recipient key) but was never tagged and never published
  to Packagist. That fix ships in `0.9.2`.

## [0.9.0] — 2026-06-29

Coordinated `0.9.0` across all 8 SDKs, marking the post-quantum ML-KEM transport
milestone. Runbook: `docs/sdk-release-audit-2026-06-29.md` (monorepo).

### Added

- **ML-KEM768 CipherHash encrypted transport** (PQ Phase E), migrating the
  transport off classical NaCl.
- Multi-recipient stackable (NFT) transfer builder, plus claim and read fixes.
- `hasBundle()` (JS parity).
- `mlkem768` keygen + decrypt vector and a "decrypt their message" ML-KEM768
  cross-validation; `buffer_withdraw_conservation` regression lock;
  `tokenCreation`, `walletCreation`, and `shadowWalletClaim` cross-SDK parity
  vectors in the self-test.
- The repo's first CI workflow, with a PHPStan static-analysis gate and the
  self-test parity gate.

### Fixed

- The wire payload now emits validator-compatible `MoleculeInput` / `AtomInput`.
- `burnToken` rebuilt as the JS-canonical 3-atom zero-sum molecule.
- PHP 8.4+ implicit-nullable deprecations resolved; PHPStan tightened to 8.5.
- Two drifted test properties corrected, and the live-server tests gated so they
  no longer fail an offline run.

### Removed

- Dead `QueryUserActivity` query, dead `QueryLinkIdentifierMutation` and its
  co-orphaned `ResponseIdentifier`, and the dead `Standard*` framework.

### Changed

- The canonical ML-KEM768 envelope is designated in the docblocks, distinguishing
  it from the classical NaCl path.

### Notes

- Local version `0.8.2` was staged on 2026-06-22 (the multi-recipient stackable
  transfer builder) but was never tagged or published; it reaches consumers here.

## [0.8.1] — 2026-06-15

### Fixed

- The ContinuID I-atom metadata is now populated, completing 6-SDK
  molecular-hash parity.

### Added

- `buffer_deposit_conservation` vector assertion (the PHP SDK is a reference
  anchor for it) and a synced fixture.

### Changed

- README notes that network reads are fresh by construction (no response cache).

## [0.8.0] - 2026-06-06

Cross-SDK alignment release — brings the PHP SDK to cryptographic + structural
parity with the JavaScript reference and the rest of the 0.8.0 SDK line
(JS/TS/Python/Kotlin). Version bumped `0.6.4` → `0.8.0` to match the ecosystem.

### Added
- **ML-KEM768 (post-quantum) support** on `Wallet` — key generation, encryption,
  and decryption — via a `noble-postquantum` bridge (`bin/noble-mlkem-bridge.js`),
  producing byte-identical keys to the JS SDK.
- Missing GraphQL query and mutation types, for full API coverage.
- Cross-SDK test-vector validation: `PatentVectorValidationTest` (generate_secret,
  continuid_chain, base17, multi-isotope, bigint-carry, WOTS+ two-pass,
  atom_value_format) and `CrossPlatformVectorsTest` (SHAKE256, bundle_hash,
  wallet_generation) against the shared canonical masters.

### Fixed
- **Policy ContinuID signing (F-3):** `addPolicyAtom` now signs the R-atom from the
  established source wallet (not a freshly-created wallet), so policy molecules pass
  ContinuID validation — matching `createRule`.
- UTXO balance debit for V/B isotopes; T-isotope amount handling.
- Value-transfer self-check: transfers now balance to a zero sum.
- R-atom construction aligned with the other SDKs.

### Changed
- `generateKey` normalized for cross-SDK byte parity.
- Atoms no longer auto-inject `pubkey`/`characters`; metadata must be published
  explicitly (matches the JS reference).
- Upgraded `webonyx/graphql-php` to v15; updated dependency requirements.
- Cryptography aligned with the JavaScript reference implementation throughout.

## Earlier releases

See the git tag history (`0.6.4`, `0.4.0`, `0.2.0`, `0.1.x`) on GitHub/Packagist.

[Unreleased]: https://github.com/WishKnish/KnishIO-Client-PHP/compare/1.9.0...HEAD
[1.9.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.9.0
[1.8.2]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.8.2
[1.8.1]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.8.1
[1.8.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.8.0
[1.7.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.7.0
[1.6.1]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.6.1
[1.6.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.6.0
[1.5.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.5.0
[1.4.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.4.0
[1.3.2]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.3.2
[1.3.1]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.3.1
[1.3.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.3.0
[1.2.1]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.2.1
[1.2.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.2.0
[1.1.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.1.0
[1.0.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/1.0.0
[0.9.2]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/0.9.2
[0.9.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/0.9.0
[0.8.1]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/0.8.1
[0.8.0]: https://github.com/WishKnish/KnishIO-Client-PHP/releases/tag/0.8.0
