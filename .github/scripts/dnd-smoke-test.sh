#!/usr/bin/env bash
# Smoke test for subdomains/dnd: runs the API on PHP's built-in server with an empty data folder
# and walks through logins, player accounts and who-sees-what. Used by deploy-dnd.yml before uploading.
set -euo pipefail
SRC="$(cd "$(dirname "$0")/../../subdomains/dnd" && pwd)"
# Works on a copy: a data/ folder in the checkout is never touched.
WORK=$(mktemp -d); cp "$SRC"/*.php "$SRC"/index.html "$WORK"/; cd "$WORK"

for f in *.php; do php -l "$f"; done
sed -n '/^<script>$/,/^<\/script>$/p' index.html | sed '1d;$d' > /tmp/dnd-app.js
node --check /tmp/dnd-app.js && echo "index.html script: syntax OK"

php -S 127.0.0.1:8099 >/tmp/dnd-php.log 2>&1 &
SERVER=$!
trap 'kill $SERVER; tail -20 /tmp/dnd-php.log; rm -rf "$WORK"' EXIT
sleep 1
J=/tmp/dnd-jars; rm -rf $J; mkdir -p $J; touch $J/dm $J/alice $J/bob $J/bob2
fails=0

# call <who> <action> <json> -> sets CODE and BODY
call() {
  local out
  out=$(curl -s -w '\n%{http_code}' -b "$J/$1" -c "$J/$1" -H 'Content-Type: application/json' \
        -X POST "http://127.0.0.1:8099/api.php?c=doip&action=$2" -d "${3:-{\}}")
  CODE=${out##*$'\n'}; BODY=${out%$'\n'*}
}
check() {  # check <description> <expected code> [jq expression that must be true]
  local ok=1
  [ "$CODE" = "$2" ] || ok=0
  if [ $ok = 1 ] && [ -n "${3:-}" ]; then [ "$(echo "$BODY" | jq -r "$3")" = "true" ] || ok=0; fi
  if [ $ok = 1 ]; then echo "ok   $1"; else echo "FAIL $1 (HTTP $CODE): $BODY"; fails=$((fails+1)); fi
}
# item <type> <title> <access> [id] [rev, default 1]
item() { echo "{\"item\":{\"type\":\"${1}\",\"title\":\"${2}\",\"body\":\"x\",\"access\":\"${3}\"${4:+,\"id\":\"$4\",\"rev\":${5:-1}}}}"; }

call dm status;                                   check "fresh campaign needs DM setup" 200 '.dmSetup == true'
call dm dm_setup '{"password":"dmsecret1"}';       check "DM sets password" 200
call alice register '{"name":"Alice","password":"alicepw1","campaignPassword":"x"}'
                                                  check "no accounts before campaign password" 403
call dm set_player_password '{"password":"campaign1"}'; check "DM sets campaign password" 200
call alice register '{"name":"Alice","password":"alicepw1","campaignPassword":"wrong"}'
                                                  check "wrong campaign password refused" 401
call alice register '{"name":"Alice","password":"alicepw1","campaignPassword":"campaign1"}'
                                                  check "Alice registers" 200
call bob register '{"name":"alice","password":"bobpw123","campaignPassword":"campaign1"}'
                                                  check "name taken (case-insensitive)" 409
call bob register '{"name":"Bob","password":"bobpw123","campaignPassword":"campaign1"}'
                                                  check "Bob registers" 200
call alice status;                                check "Alice is logged in as herself" 200 '.me.name == "Alice" and .role == "player"'
call alice logout
call alice login '{"name":"ALICE","password":"nope"}'; check "wrong password refused" 401
call alice login '{"name":"ALICE","password":"alicepw1"}'; check "Alice logs in (name case-insensitive)" 200

call alice save_item "$(item note Shared all)";   check "Alice: shared note" 200 '.item.updatedBy == "Alice" and .item.owner == "alice"'; A=$(echo "$BODY" | jq -r .item.id)
call alice save_item "$(item note Diary owner)";  check "Alice: only-me note" 200 '.item.access == "owner"'; B=$(echo "$BODY" | jq -r .item.id)
call alice save_item "$(item note ForDM owner_dm)"; check "Alice: me+DM note" 200; C=$(echo "$BODY" | jq -r .item.id)
call alice save_item "$(item note Sneaky dm)";    check "player can't make DM-only (becomes me+DM)" 200 '.item.access == "owner_dm"'
call alice save_item "$(item pc AlicePC owner)";  P=$(echo "$BODY" | jq -r .item.id)
call dm save_item "$(item note Secret dm)";       check "DM: DM-only note" 200 '.item.dmOnly == true'; D=$(echo "$BODY" | jq -r .item.id)

call bob load;   check "Bob sees only shared entries" 200 "(.items | has(\"$A\")) and ((.items | has(\"$B\")) or (.items | has(\"$C\")) or (.items | has(\"$D\")) | not) and .players == null"
call dm load;    check "DM sees shared + me+DM + DM-only, not only-me" 200 "(.items | has(\"$A\")) and (.items | has(\"$C\")) and (.items | has(\"$D\")) and (.items | has(\"$B\") | not) and (.players | length) == 2"
call alice load; check "Alice sees her own, not DM-only" 200 "(.items | has(\"$B\")) and (.items | has(\"$C\")) and (.items | has(\"$D\") | not)"

call bob save_item "$(item note Hijack all "$B")"; check "Bob can't overwrite Alice's private note" 403
call bob delete_item "{\"id\":\"$C\"}";            check "Bob can't delete Alice's me+DM note" 403
call dm delete_item "{\"id\":\"$C\"}";             check "DM can't delete a player's private note" 403
call dm save_item "$(item note ForDM all "$C")";   check "DM edits me+DM note, visibility stays" 200 '.item.access == "owner_dm" and .item.owner == "alice"'
call alice inv "{\"op\":\"add\",\"id\":\"$P\",\"data\":{\"name\":\"Gem\"}}"; check "editing inventories is off by default" 403
call alice set_manual_inv '{"on":true}';         check "players can't switch it on" 403
call dm set_manual_inv '{"on":true}';            check "DM allows editing inventories" 200 '.manualInv == true'
call bob inv "{\"op\":\"add\",\"id\":\"$P\",\"data\":{\"name\":\"Gem\"}}"; check "Bob can't touch Alice's private inventory" 404
call alice inv "{\"op\":\"add\",\"id\":\"$P\",\"data\":{\"name\":\"Gem\"}}"; check "Alice uses her own inventory" 200
call dm set_manual_inv '{"on":false}'
call alice load; check "switched off again: items stay, read-only" 200 ".manualInv == false and .items[\"$P\"].inv[0].name == \"Gem\""

call dm save_item "$(item note Shared owner "$A")"; check "DM hides a shared entry for themselves" 200 '.item.owner == "dm" and .item.access == "owner"'
call alice load; check "...then Alice no longer sees it" 200 "(.items | has(\"$A\") | not)"
call bob save_item "$(item note Mine all)"; E=$(echo "$BODY" | jq -r .item.id)
call alice save_item "$(item note Mine owner "$E")"; check "non-owner can't make an entry private" 200 '.item.access == "all"'

call bob change_password '{"old":"bobpw123","new":"bobpw456"}'; check "Bob changes his password" 200
call bob load;                                    check "...and stays logged in" 200
call bob2 login '{"name":"Bob","password":"bobpw123"}'; check "old password no longer works" 401
call dm reset_player_password '{"id":"bob","password":"reset123"}'; check "DM resets Bob's password" 200
call bob load;                                    check "...which logs Bob out" 401
call bob login '{"name":"Bob","password":"reset123"}'; check "Bob logs in with the new one" 200
call alice reset_player_password '{"id":"bob","password":"hacked1"}'; check "players can't reset passwords" 403

curl -s -b $J/dm "http://127.0.0.1:8099/api.php?c=doip&action=export" > /tmp/dnd-export.json
jq -e "(.items | has(\"$B\") | not) and (.items | has(\"$D\"))" /tmp/dnd-export.json >/dev/null \
  && echo "ok   DM backup leaves out players' only-me entries" || { echo "FAIL export"; fails=$((fails+1)); }

# Two people editing the same entry
call bob save_item "$(item quest Lost all)"; Q=$(echo "$BODY" | jq -r .item.id); check "a new entry starts at rev 1" 200 '.item.rev == 1'
call alice save_item "{\"item\":{\"type\":\"quest\",\"title\":\"Lost mine\",\"body\":\"two pages\",\"id\":\"$Q\",\"rev\":1}}"; check "Alice saves the entry" 200 '.item.rev == 2'
call bob save_item "$(item quest Old all "$Q")"; check "Bob's older copy is refused and he gets hers" 409 '.item.body == "two pages" and .item.rev == 2'
call dm patch_item "{\"id\":\"$Q\",\"access\":\"dm\"}"; check "one-click 'DM only' keeps the text" 200 '.item.body == "two pages" and .item.access == "dm" and .item.rev == 3'
call bob patch_item "{\"id\":\"$Q\",\"access\":\"all\"}"; check "players can't change a hidden entry" 404
call dm patch_item "{\"id\":\"$Q\",\"access\":\"all\",\"fields\":{\"status\":\"open\"}}"; check "...the DM publishes it and sets a field" 200 '.item.access == "all" and .item.fields.status == "open"'
call bob patch_item "{\"id\":\"$Q\",\"access\":\"owner\"}"; check "its creator may make it private" 200 '.item.owner == "bob" and .item.access == "owner"'
call dm patch_item "{\"id\":\"$Q\",\"access\":\"all\"}"; check "...and then the DM can't publish it" 404

# Data that can't be stored, and D&D Beyond data sent by the browser
call alice save_item '{"item":{"type":"pc","title":"Bad","fields":{"level":1e999},"ddb":{"level":"<img src=x>","n":1e999}}}'; check "D&D Beyond data from the browser is ignored" 200 '.item.ddb == null'
call alice load; check "...and the campaign is still readable" 200
call alice save_item '{"item":{"type":"event","title":"NoStart","date":null,"endDate":{"y":1,"m":1,"d":1}}}'; check "an end date without a start is dropped" 200 '.item.endDate == null'

# Trash
call bob save_item "$(item note Oops all)"; O=$(echo "$BODY" | jq -r .item.id)
call dm log "{\"id\":\"$O\",\"op\":\"add\",\"data\":{\"text\":\"hidden\",\"access\":\"dm\"}}"
call alice delete_item "{\"id\":\"$O\"}"; check "Alice deletes a shared entry" 200
call bob load;  check "...it is gone" 200 "(.items | has(\"$O\") | not)"
call bob save_item "$(item note Oops all "$O")"; check "saving a deleted entry is refused" 409
call bob trash; check "...it is in the trash, without its content" 200 ".trash[0].id == \"$O\" and .trash[0].deletedBy == \"Alice\" and (.trash[0] | has(\"log\") | not)"
call bob purge "{\"id\":\"$O\"}"; check "shared entries can't be deleted for good" 403
call bob restore "{\"id\":\"$O\"}"; check "Bob restores it" 200 '.item.title == "Oops" and (.item | has("deletedAt") | not)'
call dm load;   check "...with the DM's hidden note" 200 ".items[\"$O\"].log[0].text == \"hidden\""
call bob save_item "$(item note Diary2 owner)"; O2=$(echo "$BODY" | jq -r .item.id)
call bob delete_item "{\"id\":\"$O2\"}"; call dm trash; check "the DM doesn't see a private entry in the trash" 200 "([.trash[].id] | index(\"$O2\")) == null"
call bob purge "{\"id\":\"$O2\"}"; check "Bob deletes his private entry for good" 200

# Calendar: dates follow their month
call bob save_item '{"item":{"type":"event","title":"Fair","date":{"y":1491,"m":3,"d":10}}}'; V=$(echo "$BODY" | jq -r .item.id)
call dm load; CAL=$(echo "$BODY" | jq -c '.calendar')
call dm save_calendar "$(echo "$CAL" | jq -c '{calendar: (.months |= [{name:"Newmonth",days:5}] + .)}')"; check "DM adds a month in front" 200 '.calendar.months[0].name == "Newmonth" and .calendar.current.m == 1'
call bob load; check "...the event stays in its month" 200 ".items[\"$V\"].date.m == 4 and .calendar.months[4].name == \"Ches\""
call dm save_calendar "$(echo "$CAL" | jq -c '{calendar: (.months |= .[0:2]), calRev: 1}')"; check "a month with dates can't be removed" 409
call dm save_calendar "$(echo "$CAL" | jq -c '{calendar: (.current.m = 1), calRev: 1}')"; check "DM removes the added month again" 200 '.calendar.months[3].name == "Ches" and .calendar.current.m == 0'
call bob save_item '{"calRev":1,"item":{"type":"event","title":"Late","date":{"y":1491,"m":4,"d":10}}}'; check "a date from an outdated month list is refused" 409 '.calendar.rev == 2'
call dm set_date '{"date":{"y":1491,"m":0,"d":2}}'; check "...also as today's date" 409
call bob load; check "...the event is still in Ches" 200 ".items[\"$V\"].date.m == 3"

# NPC statblocks (DM only until published) and journal notes with their own visibility
call dm save_item "$(item npc Sildar all)";        N=$(echo "$BODY" | jq -r .item.id)
call dm statblock "{\"id\":\"$N\",\"statblock\":{\"name\":\"Sildar\",\"ac\":\"16\"}}"; check "DM adds a statblock (private by default)" 200 '.item.statblock.ac == "16" and (.item.statblockPublic // false) == false'
call alice load;  check "players don't get a private statblock" 200 "(.items[\"$N\"] | has(\"statblock\") | not)"
call alice statblock "{\"id\":\"$N\",\"public\":true}"; check "players can't publish statblocks" 403
call dm statblock "{\"id\":\"$N\",\"public\":true}";    check "DM publishes the statblock" 200
call alice load;  check "...then players see it" 200 ".items[\"$N\"].statblock.name == \"Sildar\""
call alice log "{\"id\":\"$N\",\"op\":\"add\",\"data\":{\"text\":\"Met him\",\"access\":\"all\"}}";   check "Alice: shared note on an NPC" 200; L1=$(echo "$BODY" | jq -r '.item.log[-1].id')
call alice log "{\"id\":\"$N\",\"op\":\"add\",\"data\":{\"text\":\"I trust him\",\"access\":\"owner\"}}"; check "Alice: only-me note" 200; L2=$(echo "$BODY" | jq -r '.item.log[-1].id')
call alice log "{\"id\":\"$N\",\"op\":\"add\",\"data\":{\"text\":\"Tell DM\",\"access\":\"dm\"}}";     check "player's DM-only note becomes me+DM" 200 '.item.log[-1].access == "owner_dm"'; L3=$(echo "$BODY" | jq -r '.item.log[-1].id')
call dm log "{\"id\":\"$N\",\"op\":\"add\",\"data\":{\"text\":\"He is a spy\",\"access\":\"dm\"}}";       check "DM: DM-only note" 200
call bob load;    check "Bob sees only the shared note" 200 "[.items[\"$N\"].log[].text] == [\"Met him\"]"
call dm load;     check "DM sees shared, me+DM and DM notes, not only-me" 200 "([.items[\"$N\"].log[].text] | sort) == ([\"He is a spy\",\"Met him\",\"Tell DM\"] | sort)"
call bob log "{\"id\":\"$N\",\"op\":\"delete\",\"note\":\"$L2\"}";  check "Bob can't touch Alice's only-me note" 409
call bob log "{\"id\":\"$N\",\"op\":\"update\",\"note\":\"$L1\",\"data\":{\"text\":\"x\",\"base\":\"older\"}}"; check "a note someone else changed isn't overwritten" 409 "([.item.log[].text] == [\"Met him\"])"
call dm log "{\"id\":\"$N\",\"op\":\"delete\",\"note\":\"$L3\"}";   check "DM can't delete a player's me+DM note" 403
call bob log "{\"id\":\"$N\",\"op\":\"update\",\"note\":\"$L1\",\"data\":{\"text\":\"Met him at the inn\",\"access\":\"owner\"}}"
                  check "Bob edits the shared text but can't make Alice's note private" 200 "(.item.log[] | select(.id == \"$L1\") | .text == \"Met him at the inn\" and .access == \"all\")"
call dm save_item "$(item npc Sildar all "$N")";   check "saving the entry keeps statblock and notes (DM sees 3 of 4)" 200 '.item.statblock.name == "Sildar" and (.item.log | length) == 3'

# Combat: enemies hidden from players until their first turn, players can't touch enemies, a double "end turn" can't skip anyone
call dm save_item "$(item pc Hero all)";          H=$(echo "$BODY" | jq -r .item.id)
call alice combat '{"op":"start","party":[],"enemies":[{"name":"Goblin","count":1}]}'; check "players can't start a combat" 403
call dm combat "{\"op\":\"start\",\"party\":[\"$H\"],\"enemies\":[{\"name\":\"Goblin\",\"count\":2,\"ac\":\"15\",\"hp\":\"7\",\"initBonus\":2}]}"
                  check "DM starts a combat with a PC and 2 goblins" 200 '(.combat.list | length) == 3 and ([.combat.list[].name] | index("Goblin 2")) != null'
HC=$(echo "$BODY" | jq -r '.combat.list[] | select(.side=="party") | .id'); G1=$(echo "$BODY" | jq -r '.combat.list[] | select(.name=="Goblin 1") | .id')
call alice combat_get; check "players don't see enemies yet" 200 '[.combat.list[].side] == ["party"]'
call alice load;       check "...not in load either" 200 '[.combat.list[].side] == ["party"]'
call alice combat "{\"op\":\"update\",\"cid\":\"$HC\",\"data\":{\"init\":25}}"; check "a player sets the hero's initiative" 200
call alice combat "{\"op\":\"hp\",\"cid\":\"$G1\",\"delta\":-3}";           check "players can't change an enemy" 403
call dm combat "{\"op\":\"update\",\"cid\":\"$G1\",\"data\":{\"init\":5}}"
call dm combat '{"op":"roll"}';  check "DM rolls for the other goblin" 200 '[.combat.list[].init | select(. == null)] | length == 0'
call dm combat '{"op":"begin"}'; check "round 1 starts with the hero (init 25)" 200 ".combat.round == 1 and .combat.turnId == \"$HC\""
call alice combat "{\"op\":\"effect_add\",\"cid\":\"$HC\",\"data\":{\"label\":\"Haste\",\"rounds\":2,\"conc\":true}}"; check "a player tracks Haste for 2 rounds" 200
call alice combat "{\"op\":\"next\",\"expect\":\"$HC\"}"; check "a player ends the hero's turn" 200; T=$(echo "$BODY" | jq -r .combat.turnId)
call alice combat "{\"op\":\"next\",\"expect\":\"$HC\"}"; check "a second click on the same turn is refused" 409
call alice combat "{\"op\":\"next\",\"expect\":\"$T\"}";  check "players can't end an enemy's turn" 403
call alice combat_get; check "the enemy whose turn it is is now visible, without AC/HP" 200 "(.combat.list | map(select(.side==\"enemy\")) | length) == 1 and (.combat.list[] | select(.side==\"enemy\") | has(\"hp\") or has(\"ac\") | not)"
call dm combat "{\"op\":\"hp\",\"cid\":\"$G1\",\"delta\":-4}"; check "DM: 4 damage leaves the goblin bloodied" 200 "(.combat.list[] | select(.id==\"$G1\") | .hp) == 3"
call dm combat "{\"op\":\"next\",\"expect\":\"$T\"}"; T=$(echo "$BODY" | jq -r .combat.turnId)
call dm combat "{\"op\":\"next\",\"expect\":\"$T\"}"; check "round 2: Haste counts down to 1" 200 ".combat.round == 2 and .combat.turnId == \"$HC\" and (.combat.list[] | select(.id==\"$HC\") | .effects[0].rounds) == 1"
call dm combat "{\"op\":\"update\",\"cid\":\"$HC\",\"data\":{\"maxHp\":40,\"hp\":40,\"passive\":14}}"; check "passive Perception can be set" 200 "(.combat.list[] | select(.id==\"$HC\") | .passive) == 14"
call alice combat "{\"op\":\"effect_add\",\"cid\":\"$HC\",\"data\":{\"label\":\"Bless\",\"conc\":true}}"
                  check "a new concentration ends the old one" 200 "[.combat.list[] | select(.id==\"$HC\") | .effects[] | select(.conc) | .label] == [\"Bless\"]"
call dm combat "{\"op\":\"hp\",\"cid\":\"$HC\",\"delta\":-30}"; check "30 damage while concentrating: Con save DC 15" 200 "(.combat.list[] | select(.id==\"$HC\") | .concCheck == 15 and .hp == 10)"
call alice combat_get; check "players see the event" 200 '[.combat.events[].t | select(test("DC 15"))] | length == 1'
call alice combat "{\"op\":\"conc\",\"cid\":\"$HC\",\"kept\":false}"; check "failed save ends concentration" 200 "(.combat.list[] | select(.id==\"$HC\") | (.concCheck == null) and ([.effects[] | select(.conc)] | length) == 0)"
call alice combat "{\"op\":\"update\",\"cid\":\"$HC\",\"data\":{\"reaction\":true}}"; check "a player marks the reaction used" 200
call dm combat "{\"op\":\"hp\",\"cid\":\"$HC\",\"delta\":-10}"
call dm combat "{\"op\":\"hp\",\"cid\":\"$HC\",\"delta\":-1}"; check "hit while down: one failed death save" 200 "(.combat.list[] | select(.id==\"$HC\") | .hp == 0 and .deathF == 1)"
call alice combat "{\"op\":\"hp\",\"cid\":\"$HC\",\"delta\":5}"; check "healing resets death saves" 200 "(.combat.list[] | select(.id==\"$HC\") | .hp == 5 and .deathF == 0)"
call dm combat "{\"op\":\"next\",\"expect\":\"$HC\"}"; T=$(echo "$BODY" | jq -r .combat.turnId)
call dm combat "{\"op\":\"next\",\"expect\":\"$T\"}"; T=$(echo "$BODY" | jq -r .combat.turnId)
call dm combat "{\"op\":\"next\",\"expect\":\"$T\"}"; check "the reaction comes back on the hero's next turn" 200 "(.combat.list[] | select(.id==\"$HC\") | .reaction) == false"
EF="{\"op\":\"effect_add\",\"cid\":\"$HC\",\"data\":{\"label\":\"Shield\",\"rounds\":1}}"
call dm combat "$EF"; call dm combat '{"op":"combat_noop"}'; check "unknown combat change refused" 400
call dm combat_get; R0=$(echo "$BODY" | jq -r .combat.round)
call dm combat "{\"op\":\"next\",\"expect\":\"$HC\"}"; T=$(echo "$BODY" | jq -r .combat.turnId)
call dm combat "{\"op\":\"next\",\"expect\":\"$T\"}"; T=$(echo "$BODY" | jq -r .combat.turnId)
call dm combat "{\"op\":\"next\",\"expect\":\"$T\"}"; check "Shield runs out on the hero's turn" 200 "([.combat.list[] | select(.id==\"$HC\") | .effects[] | select(.label==\"Shield\")] | length) == 0 and (.combat | has(\"undo\") | not)"
call dm combat "{\"op\":\"prev\",\"expect\":\"$HC\"}"; check "back one turn brings it back" 200 "([.combat.list[] | select(.id==\"$HC\") | .effects[] | select(.label==\"Shield\") | .rounds]) == [1] and .combat.turnId == \"$T\" and .combat.round == $R0"
# Undo gives back what the turn change took, not what someone removed since
call dm combat "{\"op\":\"effect_add\",\"cid\":\"$HC\",\"data\":{\"label\":\"Hex\",\"rounds\":5}}"; X=$(echo "$BODY" | jq -r ".combat.list[] | select(.id==\"$HC\") | .effects[] | select(.label==\"Hex\") | .id")
call dm combat "{\"op\":\"next\",\"expect\":\"$T\"}"
call dm combat "{\"op\":\"effect_remove\",\"cid\":\"$HC\",\"eid\":\"$X\"}"
call dm combat "{\"op\":\"prev\",\"expect\":\"$HC\"}"; check "undo leaves removed effects removed" 200 "[.combat.list[] | select(.id==\"$HC\") | .effects[].label] == [\"Shield\"]"
call dm combat '{"op":"end"}';  check "DM ends the combat" 200 '.combat == null'

call dm remove_player '{"id":"bob"}';             check "DM removes Bob" 200 '(.players | length) == 1'
call bob load;                                    check "...and Bob is logged out" 401
call bob2 register '{"name":"Bob","password":"newbob12","campaignPassword":"campaign1"}'; check "a new Bob may register" 200
call bob2 status; check "...but doesn't get the old Bob's id" 200 '.me.name == "Bob" and .me.id != "bob"'
B0=$(ls data/campaigns/doip/backup-*.php 2>/dev/null | wc -l); [ "$B0" = 1 ] && ! grep -q '"Hero"' data/campaigns/doip/backup-*.php \
  && echo "ok   the daily backup holds the state before the day's changes" || { echo "FAIL daily backup"; fails=$((fails+1)); }
call dm logout; call dm login '{"role":"dm","password":"dmsecret1"}'; check "DM logs in again" 200

echo; if [ $fails -gt 0 ]; then echo "$fails check(s) failed"; exit 1; fi; echo "All checks passed"
