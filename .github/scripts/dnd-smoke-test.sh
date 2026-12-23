#!/usr/bin/env bash
# Smoke test for subdomains/dnd: runs the API on PHP's built-in server with an empty data folder
# and walks through logins, player accounts and who-sees-what. Used by deploy-dnd.yml before uploading.
set -euo pipefail
SRC="$(cd "$(dirname "$0")/../../subdomains/dnd" && pwd)"
# Works on a copy: a data/ folder in the checkout is never touched.
WORK=$(mktemp -d); cp "$SRC"/*.php "$SRC"/index.html "$SRC"/srd.json "$WORK"/; cd "$WORK"

for f in *.php; do php -l "$f"; done
sed -n '/^<script>$/,/^<\/script>$/p' index.html | sed '1d;$d' > /tmp/dnd-app.js
node --check /tmp/dnd-app.js   # on its own line: "x && echo" would not stop the script when x fails
echo "index.html script: syntax OK"

jq -e '([.e[].k] | group_by(.) | map({(.[0]): length}) | add) as $n | $n.condition == 15 and $n.spell == 339 and $n.monster == 330 and $n.item == 258
  and all(.e[]; (.n | length) > 0 and ((.t | length) > 0 or .sb != null))' srd.json >/dev/null
echo "srd.json: complete"

php -S 127.0.0.1:8099 >/tmp/dnd-php.log 2>&1 &
SERVER=$!
trap 'kill $SERVER; tail -20 /tmp/dnd-php.log; rm -rf "$WORK"' EXIT
sleep 1
J=/tmp/dnd-jars; rm -rf $J; mkdir -p $J; touch $J/dm $J/alice $J/bob $J/bob2 $J/nobody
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
# An enemy the DM hides during its turn stays hidden when the turn is taken back
call dm combat_get; [ "$(echo "$BODY" | jq -r .combat.turnId)" = "$T" ] && call dm combat "{\"op\":\"next\",\"expect\":\"$T\"}"; call dm combat "{\"op\":\"next\",\"expect\":\"$HC\"}"; T1=$(echo "$BODY" | jq -r .combat.turnId)
call dm combat "{\"op\":\"update\",\"cid\":\"$T1\",\"data\":{\"revealed\":false}}"; call dm combat "{\"op\":\"prev\",\"expect\":\"$T1\"}"; call alice combat_get
check "an enemy the DM hid stays hidden after 'back one turn'" 200 "([.combat.list[].id] | index(\"$T1\")) == null and .combat.turnId == \"$HC\""
call dm combat '{"op":"end"}';  check "DM ends the combat" 200 '.combat == null'

# Fight summary: only the DM gets it, with what the players never saw marked
call dm load; check "the ended fight left a summary for the DM" 200 '(.fights | length) == 1 and .fights[0].rounds >= 2 and ([.fights[0].list[] | select(.name=="Hero") | .downs] == [1]) and ([.fights[0].list[] | select(.name=="Hero") | .taken] == [40])'; F=$(echo "$BODY" | jq -r '.fights[0].id')
call alice load; check "...players don't get it" 200 '.fights == null and .encounters == null and .dmScreen == null'
call alice fight_done "{\"id\":\"$F\"}"; check "...and can't dismiss it" 403
call dm fight_done "{\"id\":\"$F\"}"; check "DM dismisses it" 200 '.fights == []'
call dm combat '{"op":"start","party":[],"enemies":[{"name":"Lurker","count":1,"cr":"5"},{"name":"Rat","count":1}]}'; LU=$(echo "$BODY" | jq -r '.combat.list[] | select(.name=="Lurker") | .id')
call dm combat "{\"op\":\"update\",\"cid\":\"$LU\",\"data\":{\"init\":-10}}"; call dm combat '{"op":"roll"}'; call dm combat '{"op":"begin"}'
call dm combat "{\"op\":\"remove\",\"cid\":\"$LU\"}"; call alice combat_get; check "players don't learn of a removed hidden enemy" 200 '(tostring | contains("Lurker") | not)'
call dm combat '{"op":"end"}'; check "...the DM's summary has it, marked as never seen" 200 '[.fights[-1].list[] | select(.name=="Lurker") | .seen, .cr] == [false, "5"]'
call dm combat '{"op":"start","party":[],"enemies":[{"name":"Rat"}]}'; call dm combat '{"op":"end"}'; check "a fight that never began leaves no summary" 200 'has("fights") | not'

# Saved encounters
call alice encounter '{"op":"save","encounter":{"name":"x","enemies":[{"name":"y"}]}}'; check "players can't save encounters" 403
call dm encounter '{"op":"save","encounter":{"name":"Bridge","enemies":[{"name":"Goblin","count":3,"cr":"1/4","ac":"15","hp":"7","sb":{"name":"Goblin","dex":14}}]}}'; check "DM saves an encounter" 200 '.encounters[0].enemies[0].count == 3 and .encounters[0].enemies[0].sb.dex == 14'; E=$(echo "$BODY" | jq -r .id)
call dm encounter "{\"op\":\"save\",\"encounter\":{\"id\":\"$E\",\"name\":\"Bridge 2\",\"enemies\":[{\"name\":\"Ogre\"}]}}"; check "...changes it" 200 '(.encounters | length) == 1 and .encounters[0].name == "Bridge 2"'
call dm encounter '{"op":"save","encounter":{"name":"Empty","enemies":[]}}'; check "an empty one is refused" 400
call dm encounter "{\"op\":\"delete\",\"id\":\"$E\"}"; check "...deletes it" 200 '.encounters == []'

# Reveal to players
call dm save_item "$(item location Crypt dm)"; K=$(echo "$BODY" | jq -r .item.id)
call dm log "{\"id\":\"$K\",\"op\":\"add\",\"data\":{\"text\":\"trap\",\"access\":\"dm\"}}"; KN=$(echo "$BODY" | jq -r '.item.log[0].id')
call alice get_item "{\"id\":\"$K\"}"; check "a hidden entry can't be fetched by id" 404
call dm patch_item "{\"id\":\"$K\",\"access\":\"all\"}"; check "DM reveals it" 200 '.item.revealedAt != null'
call alice combat_get; check "players' pages hear of it" 200 ".reveals[-1].item == \"$K\" and .reveals[-1].title == \"Crypt\""
call alice get_item "{\"id\":\"$K\"}"; check "...without the DM's note" 200 '.item.log == []'
call dm log "{\"id\":\"$K\",\"op\":\"update\",\"note\":\"$KN\",\"data\":{\"access\":\"all\"}}"; check "DM reveals the note" 200 '.item.log[0].revealedAt != null and .item.log[0].text == "trap"'
call alice combat_get; check "...players hear of that too" 200 '.reveals[-1].what == "note"'
call dm patch_item "{\"id\":\"$K\",\"access\":\"dm\"}"; call alice combat_get; check "hidden again: no message any more" 200 "([.reveals[].item] | index(\"$K\")) == null"

# Renaming: links follow, but a hidden entry's new name must not show up in texts players read
call dm save_item '{"item":{"type":"npc","title":"Mira","access":"all","fields":{"location":"Old Inn"}}}'
MI=$(echo "$BODY" | jq -r .item.id)
call dm save_item "$(item location "Old Inn" all)"; I=$(echo "$BODY" | jq -r .item.id)
call bob save_item '{"item":{"type":"note","title":"Trip","access":"owner","body":"In the [[old inn]] and [[Old Inn|there]], not [[Old Inn 2]]"}}'; TR=$(echo "$BODY" | jq -r .item.id)
call alice log "{\"id\":\"$MI\",\"op\":\"add\",\"data\":{\"text\":\"at [[Old Inn]]\"}}"
call alice save_item "$(item location 'New $1 Inn' all "$I")"; check "renaming reports the entries it changed, not Bob's private one" 200 "([.linked[].id] == [\"$MI\"]) and .linked[0].fields.location == \"New \$1 Inn\" and .linked[0].log[0].text == \"at [[New \$1 Inn]]\""
call bob load; check "...links in Bob's private note follow too" 200 ".items[\"$TR\"].body == \"In the [[New \$1 Inn]] and [[New \$1 Inn|there]], not [[Old Inn 2]]\" and .items[\"$TR\"].rev == 2"
call dm save_item "$(item npc Volo all)"; VO=$(echo "$BODY" | jq -r .item.id)
call dm log "{\"id\":\"$VO\",\"op\":\"add\",\"data\":{\"text\":\"hides in [[Mill]]\",\"access\":\"dm\"}}"
call alice save_item "$(item location Mill all)"; ML=$(echo "$BODY" | jq -r .item.id)
call alice save_item "$(item location Watermill all "$ML")"; check "a link in a note Alice can't see isn't reported to her" 200 '.linked == []'
call dm load; check "...but it follows" 200 ".items[\"$VO\"].log[0].text == \"hides in [[Watermill]]\""
call alice save_item "$(item location Volo all "$ML" 2)"; call dm load; check "renaming to a name that is taken leaves the links alone" 200 ".items[\"$VO\"].log[0].text == \"hides in [[Watermill]]\" and .items[\"$ML\"].title == \"Volo\""
call dm save_item "$(item npc Stranger dm)"; SG=$(echo "$BODY" | jq -r .item.id)
call bob save_item '{"item":{"type":"note","title":"Who","access":"all","body":"the [[Stranger]]"}}'; WH=$(echo "$BODY" | jq -r .item.id)
call dm save_item '{"item":{"type":"note","title":"Plan","access":"dm","body":"the [[Stranger]]"}}'; PL=$(echo "$BODY" | jq -r .item.id)
call dm save_item "$(item npc Strahd dm "$SG")"; check "renaming a hidden NPC changes the DM's own notes" 200 "[.linked[].id] == [\"$PL\"]"
call bob load; check "...but not what players read" 200 ".items[\"$WH\"].body == \"the [[Stranger]]\" and (tostring | contains(\"Strahd\") | not)"

# Rules lookup: names with links from D&D Beyond
call nobody refs_get;                             check "names need a login" 401
call alice refs '{"op":"import","rows":[{"k":"spell","n":"Aid","s":"PHB"}]}'; check "players can't add names" 403
call dm refs '{"op":"import","rows":[{"n":"Foo"}]}'; check "no names while a campaign has no DM password" 403
curl -s -H 'Content-Type: application/json' -d '{"password":"cosdmpw12"}' "http://127.0.0.1:8099/api.php?c=cos&action=dm_setup" >/dev/null
LONG=$(printf 'x%.0s' $(seq 90))
call dm refs "{\"op\":\"import\",\"rows\":[{\"k\":\"spell\",\"n\":\"Aid\",\"s\":\"PHB\",\"u\":\"https://www.dndbeyond.com/spells/1-aid\",\"t\":\"book text\"},{\"k\":\"nope\",\"n\":\"Foo\",\"u\":\"javascript:alert(1)\"},{\"n\":\"$LONG\"},\"x\"]}"
check "DM adds names: only name, kind, book and a D&D Beyond link are kept" 200 '.refs == [{"k":"spell","n":"Aid","s":"PHB","u":"https://www.dndbeyond.com/spells/1-aid"},{"k":"rule","n":"Foo","s":"Other","u":""}]'
call dm refs '{"op":"import","rows":[{"k":"spell","n":"AID","s":"PHB"}]}'; check "...the same name again replaces it" 200 '(.refs | length) == 2'
call dm refs '{"op":"import","rows":[]}';         check "...nothing to add" 400
call dm refs '{"op":"delete","s":"Other"}';       check "...and removes a book" 200 '(.refs | length) == 1'
B1=$(ls data/refs-backup.php 2>/dev/null | wc -l); [ "$B1" = 1 ] && echo "ok   the names before the last change are kept" || { echo "FAIL names backup"; fails=$((fails+1)); }
call alice refs_get;                              check "players find the names" 200 '.refs[0].n == "AID"'

# DM screen, view as player, last visit
call alice dm_screen "{\"pin\":\"$K\",\"on\":true}"; check "players can't pin" 403
call dm dm_screen "{\"pin\":\"$K\",\"on\":true}"; check "DM pins an entry" 200 ".dmScreen.pins == [\"$K\"]"
call dm dm_screen "{\"loc\":\"$I\"}"; check "...and sets the place, the pin stays" 200 ".dmScreen.loc == \"$I\" and .dmScreen.pins == [\"$K\"]"
call dm dm_screen "{\"pin\":\"$K\",\"on\":false}"; check "...and unpins" 200 '.dmScreen.pins == []'
call dm load '{"as":"player"}'; check "view as player: no hidden or private entries, no DM data" 200 ".role == \"player\" and ([.items[] | select((.access // \"all\") != \"all\")] | length) == 0 and .encounters == null and .players == null"
call dm save_item '{"as":"player","item":{"type":"note","title":"x"}}'; check "...and it can't change anything" 403
call alice load '{"as":"player"}'; check "...for a player it changes nothing" 200 '.me.id == "alice"'
call alice visit; check "first visit: nothing is new" 200 "(.since - $(date +%s) | fabs) < 5"; V1=$(echo "$BODY" | jq -r .since)
php -r '$f="data/campaigns/doip/store.php"; $g=strpos($s=file_get_contents($f),"\n")+1; $j=json_decode(substr($s,$g),true); $j["visits"]["alice"]=["since"=>1000,"last"=>time()-4*3600]; file_put_contents($f,substr($s,0,$g).json_encode($j));'
call alice visit; check "after 4 hours away a new visit starts where the last one ended" 200 "(.since - ($(date +%s) - 14400) | fabs) < 10"
S1=$(echo "$BODY" | jq -r .since); call alice visit; check "...and stays there while it lasts" 200 ".since == $S1"
call alice visit '{"mark":true}'; check "mark all as read" 200 ".since >= $V1"

call dm remove_player '{"id":"bob"}';             check "DM removes Bob" 200 '(.players | length) == 1'
call bob load;                                    check "...and Bob is logged out" 401
call bob2 register '{"name":"Bob","password":"newbob12","campaignPassword":"campaign1"}'; check "a new Bob may register" 200
call bob2 status; check "...but doesn't get the old Bob's id" 200 '.me.name == "Bob" and .me.id != "bob"'
B0=$(ls data/campaigns/doip/backup-*.php 2>/dev/null | wc -l); [ "$B0" = 1 ] && ! grep -q '"Hero"' data/campaigns/doip/backup-*.php \
  && echo "ok   the daily backup holds the state before the day's changes" || { echo "FAIL daily backup"; fails=$((fails+1)); }
call dm logout; call dm login '{"role":"dm","password":"dmsecret1"}'; check "DM logs in again" 200

echo; if [ $fails -gt 0 ]; then echo "$fails check(s) failed"; exit 1; fi; echo "All checks passed"
