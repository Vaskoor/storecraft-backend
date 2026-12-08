#!/bin/bash
# Storecraft Studio API — live endpoint QA sweep (results → ~/qa_results.txt)
set -u
PHP84="$(brew --prefix php@8.4)/bin/php"
BASE="http://localhost:8084/api/v1"
RESULTS="$HOME/qa_results.txt"
: > "$RESULTS"

say()  { echo "== $* ==" >> "$RESULTS"; }
line() { echo "$1" >> "$RESULTS"; echo >> "$RESULTS"; }

# jqpy '<python-expr over dict d>' — malformed JSON → {}
jqpy() { python3 -c '
import json, sys
try:
    d = json.load(sys.stdin)
except Exception:
    d = {}
print(eval(sys.argv[1]))
' "$1"; }

# 1. health (public)
say "1. GET /health (public)"
curl -s -m 8 "$BASE/health" >> "$RESULTS"; echo >> "$RESULTS"

# 2. auth guard
say "2. GET /stores without token (expect 401)"
curl -s -m 8 -o /dev/null -w "HTTP %{http_code}\n" "$BASE/stores" >> "$RESULTS"

# 3. login
say "3. POST /auth/login"
LOGIN=$(curl -s -m 8 -X POST "$BASE/auth/login" -H 'Content-Type: application/json' \
  -d '{"email":"demo@storecraft.test","password":"demo-password-123"}')
TOKEN=$(echo "$LOGIN" | jqpy 'd["token"] if "token" in d else "LOGIN-FAIL"')
line "token=${TOKEN:0:10}..."
AUTH="Authorization: Bearer $TOKEN"

# 4/5. tenant header contract
say "4. no X-Store-Slug (expect TENANT_MISSING)"
curl -s -m 8 "$BASE/stores/studio-decor/products" -H "$AUTH" \
  | jqpy 'd.get("code","NO-CODE")' >> "$RESULTS"
say "5. unknown slug (expect TENANT_NOT_FOUND)"
curl -s -m 8 "$BASE/stores/nope/products" -H "$AUTH" -H 'X-Store-Slug: nope' \
  | jqpy 'd.get("code","NO-CODE")' >> "$RESULTS"

# 6. scoped product list
say "6. GET studio-decor products"
PRODUCTS=$(curl -s -m 8 "$BASE/stores/studio-decor/products" -H "$AUTH" -H 'X-Store-Slug: studio-decor')
PID=$(echo "$PRODUCTS" | jqpy 'd["products"][0]["id"] if d.get("products") else "NO-PID"')
STOCK_BEFORE=$(echo "$PRODUCTS" | jqpy 'd["products"][0]["totalAvailable"] if d.get("products") else "?"')
line "firstProductId=${PID:0:12}… stockBefore=$STOCK_BEFORE productCount=$(echo "$PRODUCTS" | jqpy 'len(d.get("products",[]))')"

# 7/8. cross-tenant isolation (same owner, different store)
say "7. GET other store's product id from wrong store (expect 404)"
curl -s -m 8 -o /dev/null -w "HTTP %{http_code}\n" "$BASE/stores/himalayan-artisan/products/$PID" \
  -H "$AUTH" -H 'X-Store-Slug: himalayan-artisan' >> "$RESULTS"
say "8. PATCH other store's product from wrong store (expect 404)"
curl -s -m 8 -X PATCH -o /dev/null -w "HTTP %{http_code}\n" "$BASE/stores/himalayan-artisan/products/$PID" \
  -H "$AUTH" -H 'X-Store-Slug: himalayan-artisan' -H 'Content-Type: application/json' -d '{"price":1}' >> "$RESULTS"

# 9. foreign user
say "9. outsider access (expect TENANT_FORBIDDEN)"
OTOKEN=$(curl -s -m 8 -X POST "$BASE/auth/register" -H 'Content-Type: application/json' \
  -d "{\"name\":\"Outsider QA\",\"email\":\"outsider-$RANDOM@storecraft.test\",\"password\":\"outsider-pass-1\"}" \
  | jqpy 'd["token"] if "token" in d else ""')
curl -s -m 8 "$BASE/stores/studio-decor/products" -H "Authorization: Bearer $OTOKEN" -H 'X-Store-Slug: studio-decor' \
  | jqpy 'd.get("code","NO-CODE")' >> "$RESULTS"

# 10. pricing engine
say "10. POST /orders/calculate (2 x product @68, WELCOME10 → expect subtotal 136, disc 13.6, ship 12, tax 10.1, total 144.5)"
curl -s -m 8 -X POST "$BASE/stores/studio-decor/orders/calculate" -H "$AUTH" -H 'X-Store-Slug: studio-decor' \
  -H 'Content-Type: application/json' \
  -d "{\"items\":[{\"productId\":\"$PID\",\"qty\":2}],\"discountCode\":\"WELCOME10\",\"shippingMethod\":\"standard\"}" \
  | jqpy 'json.dumps(d.get("totals","CALC-FAILED"))' >> "$RESULTS"

say "11. discount validate unknown code (expect storefront copy)"
curl -s -m 8 -X POST "$BASE/stores/studio-decor/discounts/validate" -H "$AUTH" -H 'X-Store-Slug: studio-decor' \
  -H 'Content-Type: application/json' -d '{"code":"MISSING","subtotal":100}' \
  | jqpy 'd.get("discountError","NO-ERROR")' >> "$RESULTS"

# 12. order placement
say "12. POST /orders (COD → pending, server re-prices)"
ORDER=$(curl -s -m 8 -X POST "$BASE/stores/studio-decor/orders" -H "$AUTH" -H 'X-Store-Slug: studio-decor' \
  -H 'Content-Type: application/json' \
  -d "{\"customerName\":\"QA Customer\",\"customerEmail\":\"qa-$RANDOM@example.com\",\"paymentMethod\":\"cod\",\"shippingMethod\":\"standard\",\"discountCode\":\"WELCOME10\",\"items\":[{\"productId\":\"$PID\",\"title\":\"QA Line\",\"quantity\":2,\"price\":68}]}")
line "orderNumber=$(echo "$ORDER" | jqpy 'd["order"]["orderNumber"] if "order" in d else "ORDER-FAIL"') serverTotal=$(echo "$ORDER" | jqpy 'd["totals"]["total"] if "totals" in d else "?"') paymentStatus=$(echo "$ORDER" | jqpy 'd["order"]["paymentStatus"] if "order" in d else "?"')"

# 13/14. inventory + ledger
say "13. inventory after sale (expect stockBefore-2, committed 2)"
curl -s -m 8 "$BASE/stores/studio-decor/products/$PID" -H "$AUTH" -H 'X-Store-Slug: studio-decor' \
  | jqpy '("totalAvailable=%d committed=%d" % (d["product"]["totalAvailable"], d["product"]["committed"])) if "product" in d else "NO-PRODUCT"' >> "$RESULTS"
say "14. adjustment ledger (expect Order entry delta -2)"
curl -s -m 8 "$BASE/stores/studio-decor/inventory/adjustments" -H "$AUTH" -H 'X-Store-Slug: studio-decor' \
  | jqpy '("ledger OK: %d Order entries delta -2, newAvailable=%s" % (len([a for a in d.get("adjustments",[]) if a.get("reason")=="Order" and a.get("delta")==-2]), [a["newAvailable"] for a in d.get("adjustments",[]) if a.get("reason")=="Order" and a.get("delta")==-2][0])) if len([a for a in d.get("adjustments",[]) if a.get("reason")=="Order" and a.get("delta")==-2])>0 else "LEDGER-MISSING"' >> "$RESULTS"

# 15/16. NPR store
say "15. himalayan-artisan state"
curl -s -m 8 "$BASE/stores/himalayan-artisan/state" -H "$AUTH" -H 'X-Store-Slug: himalayan-artisan' \
  | jqpy '"currency=%s threshold=%s products=%d themes=%d liveTheme=%s" % (d.get("currency","?"), d.get("freeShippingThreshold","?"), len(d.get("products",[])), len(d.get("themes",[])), d.get("activeTheme",{}).get("name","?")) if "currency" in d else "STATE-FAILED"' >> "$RESULTS"
say "16. NPR express shipping (expect 350) + 13% tax on 2000 (expect 260)"
curl -s -m 8 -X POST "$BASE/stores/himalayan-artisan/orders/calculate" -H "$AUTH" -H 'X-Store-Slug: himalayan-artisan' \
  -H 'Content-Type: application/json' -d '{"items":[{"price":2000,"qty":1}],"shippingMethod":"express"}' \
  | jqpy '"shippingCost=%s taxAmount=%s" % (d["totals"]["shippingCost"], d["totals"]["taxAmount"]) if "totals" in d else "CALC-FAILED"' >> "$RESULTS"

# 17. GraphQL
say "17. GraphQL store + products"
curl -s -m 8 -X POST "$BASE/graphql" -H "$AUTH" -H 'X-Store-Slug: studio-decor' \
  -H 'Content-Type: application/json' \
  -d '{"query":"query { store { name currency productCount } products(first: 2) { title stockHealth } }"}' >> "$RESULTS"; echo >> "$RESULTS"

# 18/19. agent mock + apply
say "18. POST /agent (mock mode)"
AGENT=$(curl -s -m 8 -X POST "$BASE/stores/studio-decor/agent" -H "$AUTH" -H 'X-Store-Slug: studio-decor' \
  -H 'Content-Type: application/json' -d '{"prompt":"create a discount for our launch","currentRoute":"discounts"}')
line "status=$(echo "$AGENT" | jqpy 'd.get("status","?")') mock=$(echo "$AGENT" | jqpy 'd.get("mock","?")')"
say "19. POST /agent/apply with the mock's actions"
ACTIONS=$(echo "$AGENT" | jqpy 'json.dumps(d.get("actions",[]))')
curl -s -m 8 -X POST "$BASE/stores/studio-decor/agent/apply" -H "$AUTH" -H 'X-Store-Slug: studio-decor' \
  -H 'Content-Type: application/json' -d "{\"actions\":$ACTIONS}" \
  | jqpy '"ok=%s firstResult=%s" % (d.get("ok"), json.dumps(d.get("results",[])[0])) if "results" in d else "APPLY-FAILED"' >> "$RESULTS"

# 20. analytics
say "20. GET /analytics/summary"
curl -s -m 8 "$BASE/stores/studio-decor/analytics/summary" -H "$AUTH" -H 'X-Store-Slug: studio-decor' \
  | jqpy '"revenue=%s orders=%s aov=%s customers=%s" % (d["analytics"]["revenue"], d["analytics"]["orders"], d["analytics"]["averageOrderValue"], d["analytics"]["customerCount"]) if "analytics" in d else "ANALYTICS-FAILED"' >> "$RESULTS"

# 21. themes
say "21. themes list (single live invariant)"
curl -s -m 8 "$BASE/stores/studio-decor/themes" -H "$AUTH" -H 'X-Store-Slug: studio-decor' \
  | jqpy '"live=%s themeCount=%d" % ([t["name"] for t in d.get("themes",[]) if t["role"]=="live"][0] if [t for t in d.get("themes",[]) if t["role"]=="live"] else "?", len(d.get("themes",[]))) if "themes" in d else "THEMES-FAILED"' >> "$RESULTS"

echo "QA SWEEP COMPLETE" >> "$RESULTS"
echo "--- done ---"
