# One offline proof — 2026-10-30

**Slice:** the rule that decides whether a write may touch a game row.
**Status:** the rule is implemented once, and the two copies that disagreed now agree — in the safe direction.

## 1. What was found

A commerce write may only touch a game row while the account is **provably offline**. That rule is written down
in two places:

- `MssqlOnlineStatusVerifier` — the commerce path, which moves items.
- `UniversalMutationGateway::verifyOffline()` — the SDK path, which owns the character, storage and currency
  mutations.

Each copy gathered its own evidence and then decided what the evidence meant. The two copies were **not the
same rule**, and they disagreed on two edge cases:

| Case | Commerce path | SDK path | Which is right |
| :--- | :--- | :--- | :--- |
| an activity flag that could not be read (`NULL`) | treated it as "not active" and **authorized the write** | treated it as unknown evidence and refused | the SDK |
| a disconnect timestamp in the future (negative elapsed seconds) | accepted it once the absolute value exceeded the grace period | refused it | the SDK |

Both differences had the same shape: the commerce path was the **more permissive** one. Its own documentation
states the rule it was supposed to implement — *"Anything that is not proven offline keeps the account
online, so a write is never authorized by an incomplete record"* — and in these two cases it authorized the
write anyway. A write that is authorized by a record that could not be read is a write that is not proven to
be safe, and this is the one place where the platform touches a live game row.

## 2. The change

**The rule is one rule, and it is implemented once.**

`WebEngine\Backend\Omniversal\Accounts\OfflineProof` owns the decision. It takes the evidence and answers with
the **reason**, not only a boolean, because each consumer has its own sentence for each way the proof can fail
and the shared rule must not flatten them into one:

| Reason | The commerce sentence | The SDK sentence |
| :--- | :--- | :--- |
| `NO_SINGLE_SESSION` | the offline rule | *Account is not proven offline.* |
| `NOT_OFFLINE` | the offline rule | *Account is not proven offline.* |
| `GRACE_NOT_ELAPSED` | the offline rule | *Disconnect grace period is not proven elapsed.* |
| `ACTIVITY_ACTIVE` | the offline rule | *Account has active offline gameplay.* |
| `ACTIVITY_UNREADABLE` | the offline rule | *Account has active offline gameplay.* |

The two readers keep what is genuinely theirs:

- **the evidence gathering** — a different connection, a different mapping, a different table, a different
  account-identity check. `MssqlOnlineStatusVerifier` still reads the commerce `status` mapping and the
  commerce `offline_activity` tables; `UniversalMutationGateway` still reads the universal `status` domain
  and the universal `offline_systems`.
- **the sentence** — the commerce path still refuses with `AccountOfflineRequiredException`, the rule a
  consumer recognises, so a player never sees a change. The SDK path keeps its three sentences.

What moved into the shared rule is the *decision*: exactly one status record, an offline state, a grace
period that is genuinely elapsed, no observed offline gameplay, and no unreadable flag.

The activity query on both sides now asks for the flag it has to read instead of filtering on it, so a flag
that could not be read is visible as evidence instead of silently missing. The filter that selects the
interesting rows is unchanged, so the query still returns the same rows it always returned.

The change is **strictly stricter or identical** for every deployment:

- a deployment that configured no offline activity table is unaffected — the preset ships none;
- a deployment whose activity flags are readable behaves exactly as before;
- a deployment whose activity flag is `NULL` now refuses instead of authorizing the write, which is what the
  rule has always said;
- a deployment whose disconnect timestamp is in the future now refuses instead of authorizing the write.

## 3. The proof

- `tests/CommerceCore/Unit/SdkOfflineProofAuthorityTest.php` — **24 checks**: the shared rule's decision for
  every case, including the two that used to disagree; and the commerce verifier proving that it gathers the
  evidence the rule reads, that it now refuses a future timestamp and an unreadable flag, and that it keeps
  its own exception and rule.
- The compatibility gate gained a phase, **"One offline proof"** (`dev/fast.php compat`), so the
  operator-facing gate proves it: both readers ask the shared rule, neither carries a second copy of the
  grace rule, the shared rule refuses the two divergent cases, and the commerce reader agrees with it.
- Portable unit baseline: **8,755 checks / 165 isolated suites**.
- `dev/fast.php compat`: three SDK gates pass — independent composition **496**, surface compatibility
  **232** (was 222), entry point 4.
- `dev/verify.php` portable baseline: **passed**.
- No installed configuration write, live SQL, HTTP, provider, migration or activation action.

## 4. What is still open

1. **The two authorities are still two readers.** They now agree about the geometry of every container and
   about the offline proof, but the player warehouse page reads through the commerce container and the
   Editor reads through the SDK engine. Unifying the readers themselves is the next step.
2. **Profile/host authority removal** remains open.
3. The four external-schema suites still need `OMNIDRAGON_SCHEMA_REVIEW`; browser integration, live SQL
   Server credential login and deployment validation remain separate gates.
