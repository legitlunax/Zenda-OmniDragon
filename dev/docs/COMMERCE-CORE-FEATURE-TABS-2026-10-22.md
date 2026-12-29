# Commerce Core feature tabs

*2026-10-22 - VIP Store, Community Rewards, Lottery and Gift codes are now
Commerce Core sections, administered through the same gateways the player
screens use.*

This continues [COMMERCE-CORE-FEATURES-2026-10-22.md](./COMMERCE-CORE-FEATURES-2026-10-22.md),
which put those four features behind `CommerceCoreAPI`. That document made the
player screens agree with each other. This one makes the **administration**
agree with them too, and sets up the unification you are planning: one place
owns each rule, and the admin tab is just another caller.

## 1. Correction: the editors were restored

An earlier revision of this document described replacing the four AdminCP modules
with Commerce Core screens. That was a mistake, and it has been reverted.

Re-implementing a working admin panel inside Commerce Core creates a second,
thinner copy of every rule it owns. The correct merge is one implementation that
Commerce Core hosts, not two implementations that drift apart.

The four editors are their own modules again, at their original size, and every
helper they depend on is untouched:

| Module | Bytes | Depends on |
| --- | --- | --- |
| admincp/modules/vipshop.php | 11062 | inc/module-config.php, inc/vipshop-products.php, inc/vipshop-workspace.php |
| admincp/modules/voteshop.php | 16879 | inc/module-config.php, inc/module-workspace.php |
| admincp/modules/lottery.php | 5374 | inc/module-config.php, inc/lottery.php |
| admincp/modules/giftcodes.php | 8334 | inc/module-config.php |

Commerce Core keeps four sections that **front** them. A section reports the
live state through the gateway and links to the editor. It owns no form key and
is skipped by the dispatch table, so it can never intercept a post that belongs
to the editor it points at.

### Why a link and not an embed

The AdminCP already has an embedding mechanism, `adminmodules_render()`, which
includes a controller inside a workspace shell and sets
`$GLOBALS['admin_module_workspace_rendering']`. It was tempting to reuse it, and
two things rule it out:

* `adminmodules_render()` explicitly throws for `vipshop`:
  `if($id==='vipshop'||!isset($available[$id]))throw ...`. The VIP store is
  deliberately not embeddable.
* These controllers call `exit()` during render, which terminates the request
  instead of returning markup to the caller.

So the honest integration is a front door plus a link. The VIP store, community
rewards, the lottery and gift codes keep their own editors, unchanged, as the
single implementation; Commerce Core is the single place an administrator goes
looking for them, and adds the live status that only the gateway can know.

### What survives from the gateways

The gateways are additive and were not reverted: `StoreGateway`, `RewardsGateway`,
`LotteryGateway` and `GiftCodeGateway` sit in front of the untouched services, and
the player screens still use them. That work removed duplicated service calls
without removing a single admin capability.
