package gateway

import (
	"net/url"
	"net/http"
	"net/http/httptest"
	"strings"
	"testing"
	"time"
)

func TestRouteMatch(t *testing.T) {
	p, u := matchRoute("/api/v1/products/abc")
	if p != "/api/v1/products" || u != "http://catalog-api:8090" {
		t.Fatalf("unexpected route: %s %s", p, u)
	}
}
func TestUnknownRoute(t *testing.T) {
	g := New(Config{JWTSecret: []byte("01234567890123456789012345678901")})
	w := httptest.NewRecorder()
	r := httptest.NewRequest("GET", "/unknown", nil)
	g.ServeHTTP(w, r)
	if w.Code != 404 {
		t.Fatalf("got %d", w.Code)
	}
}
func TestRateLimit(t *testing.T) {
	g := New(Config{RatePerMinute: 1})
	now := time.Now()
	if !g.allow("127.0.0.1", now) || g.allow("127.0.0.1", now) {
		t.Fatal("rate limit did not apply")
	}
}
func TestPermission(t *testing.T) {
	c := claims{Role: "seller", Permissions: []string{"/api/v1/products:read"}}
	if !allowed(c, "/api/v1/products", "GET") || allowed(c, "/api/v1/products", "POST") {
		t.Fatal("permission check failed")
	}
}

func TestCustomerRoutes(t *testing.T) {
	cases := []struct{ path, prefix, target string }{
		{"/api/v1/customers/me", "/api/v1/customers", "http://customer-api:8098"},
		{"/api/v1/support/tickets", "/api/v1/support", "http://customer-api:8098"},
		{"/api/v1/admin/customers/support", "/api/v1/admin/customers", "http://customer-api:8098"},
	}
	for _, tc := range cases {
		p, u := matchRoute(tc.path)
		if p != tc.prefix || u != tc.target {
			t.Fatalf("route %s => %s %s", tc.path, p, u)
		}
	}
}

func TestNotificationAndAdminRouteMatch(t *testing.T) {
	cases := []struct{ path, prefix, target string }{
		{"/api/v1/notifications", "/api/v1/notifications", "http://notification-api:8099"},
		{"/api/v1/admin/notifications", "/api/v1/admin/notifications", "http://notification-api:8099"},
		{"/api/v1/admin/customers/support", "/api/v1/admin/customers", "http://customer-api:8098"},
	}
	for _, tc := range cases {
		p, u := matchRoute(tc.path)
		if p != tc.prefix || u != tc.target {
			t.Fatalf("route %s => %s %s", tc.path, p, u)
		}
	}
}

func TestMediaRouteMatch(t *testing.T) {
	p, u := matchRoute("/api/v1/media/42/content")
	if p != "/api/v1/media" || u != "http://media-api:8100" {
		t.Fatalf("unexpected media route: %s %s", p, u)
	}
}

func TestShippingRouteMatch(t *testing.T) {
	cases := []struct{ path, prefix, target string }{
		{"/api/v1/shipping/deliveries/mine", "/api/v1/shipping", "http://shipping-api:8104"},
		{"/api/v1/admin/shipping/deliveries", "/api/v1/admin/shipping", "http://shipping-api:8104"},
	}
	for _, tc := range cases {
		p, u := matchRoute(tc.path)
		if p != tc.prefix || u != tc.target {
			t.Fatalf("route %s => %s %s", tc.path, p, u)
		}
	}
}

func TestAnalyticsRouteMatch(t *testing.T) {
	p, u := matchRoute("/api/v1/admin/analytics/dashboard")
	if p != "/api/v1/admin/analytics" || u != "http://analytics-api:8105" {
		t.Fatalf("unexpected analytics route: %s %s", p, u)
	}
}

func TestAdminAnalyticsRouteMatch(t *testing.T) {
	p, u := matchRoute("/api/v1/admin/analytics/dashboard")
	if p != "/api/v1/admin/analytics" || u != "http://analytics-api:8105" {
		t.Fatalf("unexpected analytics route: %s %s", p, u)
	}
}

func TestOrderAndProductRouteMatch(t *testing.T) {
	for _, path := range []string{"/api/v1/orders", "/api/v1/orders/abc"} {
		p, u := matchRoute(path)
		if p != "/api/v1/orders" || u != "http://order-api:8086" {
			t.Fatalf("order route mismatch %s: %s %s", path, p, u)
		}
	}
	p, u := matchRoute("/api/v1/products")
	if p != "/api/v1/products" || u != "http://catalog-api:8090" {
		t.Fatalf("product route mismatch: %s %s", p, u)
	}
}

func TestHealthEndpointIsPublic(t *testing.T) {
	g := New(Config{JWTSecret: []byte("01234567890123456789012345678901"), Issuer: "test", Audience: "test"})
	req := httptest.NewRequest(http.MethodGet, "/health", nil)
	rec := httptest.NewRecorder()
	g.ServeHTTP(rec, req)
	if rec.Code != http.StatusOK || !strings.Contains(rec.Body.String(), `"service":"api-gateway"`) {
		t.Fatalf("health endpoint failed: %d %s", rec.Code, rec.Body.String())
	}
}
func TestOversizedRequestBodyRejected(t *testing.T) {
	g := New(Config{JWTSecret: []byte("01234567890123456789012345678901"), Issuer: "test", Audience: "test"})
	req := httptest.NewRequest(http.MethodPost, "/api/v1/orders", strings.NewReader(strings.Repeat("x", (10<<20)+1)))
	req.Header.Set("Authorization", "Bearer invalid")
	rec := httptest.NewRecorder()
	g.ServeHTTP(rec, req)
	if rec.Code != http.StatusRequestEntityTooLarge {
		t.Fatalf("expected 413, got %d", rec.Code)
	}
}

func TestAllGatewayRoutePrefixes(t *testing.T) {
	cases := []struct{ path, prefix string }{
		{"/api/v1/auth/login", "/api/v1/auth"},
		{"/api/v1/wms/reservations", "/api/v1/wms"},
		{"/api/v1/orders", "/api/v1/orders"},
		{"/api/v1/payments/intents", "/api/v1/payments"},
		{"/api/v1/sagas/123", "/api/v1/sagas"},
		{"/api/v1/fulfillments", "/api/v1/fulfillments"},
		{"/api/v1/fulfillments/shipments/abc/picking-tasks", "/api/v1/fulfillments"},
		{"/api/v1/products/123", "/api/v1/products"},
		{"/api/v1/search", "/api/v1/search"},
		{"/api/v1/prices/123", "/api/v1/prices"},
		{"/api/v1/quotes", "/api/v1/quotes"},
		{"/api/v1/cart/items", "/api/v1/cart"},
		{"/api/v1/checkouts", "/api/v1/checkouts"},
		{"/api/v1/sellers/me", "/api/v1/sellers"},
		{"/api/v1/finance/me", "/api/v1/finance"},
		{"/api/v1/admin/finance/report", "/api/v1/admin/finance"},
		{"/api/v1/customers/me", "/api/v1/customers"},
		{"/api/v1/support/tickets", "/api/v1/support"},
		{"/api/v1/admin/customers/support", "/api/v1/admin/customers"},
		{"/api/v1/notifications", "/api/v1/notifications"},
		{"/api/v1/admin/notifications", "/api/v1/admin/notifications"},
		{"/api/v1/media", "/api/v1/media"},
		{"/api/v1/reviews", "/api/v1/reviews"},
		{"/api/v1/admin/reviews", "/api/v1/admin/reviews"},
		{"/api/v1/product-reviews/123", "/api/v1/product-reviews"},
		{"/api/v1/seller-ratings/123", "/api/v1/seller-ratings"},
		{"/api/v1/promotions/campaigns", "/api/v1/promotions"},
		{"/api/v1/admin/promotions/coupons", "/api/v1/admin/promotions"},
		{"/api/v1/returns", "/api/v1/returns"},
		{"/api/v1/admin/returns", "/api/v1/admin/returns"},
		{"/api/v1/admin/refunds", "/api/v1/admin/refunds"},
		{"/api/v1/shipping", "/api/v1/shipping"},
		{"/api/v1/admin/shipping", "/api/v1/admin/shipping"},
		{"/api/v1/admin/analytics/dashboard", "/api/v1/admin/analytics"},
	}
	for _, tc := range cases {
		got, target := matchRoute(tc.path)
		if got != tc.prefix || target == "" {
			t.Errorf("%s => prefix=%q target=%q", tc.path, got, target)
		}
	}
}

func TestProtectedRouteRejectsMissingAndMalformedJWT(t *testing.T) {
	g := New(Config{JWTSecret: []byte("01234567890123456789012345678901"), Issuer: "issuer", Audience: "aud"})
	for _, token := range []string{"", "Bearer nope", "Bearer a.b.c"} {
		req := httptest.NewRequest(http.MethodGet, "/api/v1/orders", nil)
		if token != "" {
			req.Header.Set("Authorization", token)
		}
		rec := httptest.NewRecorder()
		g.ServeHTTP(rec, req)
		if rec.Code != http.StatusUnauthorized {
			t.Errorf("token %q: expected 401, got %d", token, rec.Code)
		}
	}
}

func TestHealthAndReadyzSecurityHeaders(t *testing.T) {
	g := New(Config{JWTSecret: []byte("01234567890123456789012345678901")})
	for _, path := range []string{"/health", "/readyz"} {
		rec := httptest.NewRecorder()
		g.ServeHTTP(rec, httptest.NewRequest(http.MethodGet, path, nil))
		if rec.Code != http.StatusOK {
			t.Errorf("%s: got %d", path, rec.Code)
		}
		for key, want := range map[string]string{
			"X-Content-Type-Options": "nosniff", "X-Frame-Options": "DENY",
			"Referrer-Policy": "no-referrer", "Cache-Control": "no-store",
		} {
			if got := rec.Header().Get(key); got != want {
				t.Errorf("%s %s=%q want %q", path, key, got, want)
			}
		}
		if rec.Header().Get("X-Request-ID") == "" {
			t.Errorf("%s missing request id", path)
		}
	}
}

func TestOptionsIsPublic(t *testing.T) {
	g := New(Config{})
	rec := httptest.NewRecorder()
	g.ServeHTTP(rec, httptest.NewRequest(http.MethodOptions, "/api/v1/orders", nil))
	if rec.Code != http.StatusNoContent {
		t.Fatalf("expected 204, got %d", rec.Code)
	}
}

func TestAudienceClaim(t *testing.T) {
	if !audienceOK("marketplace", "marketplace") {
		t.Fatal("string audience rejected")
	}
	if !audienceOK([]any{"other", "marketplace"}, "marketplace") {
		t.Fatal("audience array rejected")
	}
	if audienceOK([]any{"other"}, "marketplace") {
		t.Fatal("wrong audience accepted")
	}
}

func TestPermissionRequiresWriteForMutation(t *testing.T) {
	c := claims{Role: "buyer", Permissions: []string{"/api/v1/cart:read"}}
	if !allowed(c, "/api/v1/cart", http.MethodGet) {
		t.Fatal("read permission rejected")
	}
	if allowed(c, "/api/v1/cart", http.MethodPost) {
		t.Fatal("read permission allowed mutation")
	}
}

func TestWarehousePermissionIsExplicit(t *testing.T) {
	cases := []struct {
		name   string
		c      claims
		method string
		want   bool
	}{
		{"admin", claims{Role: "admin"}, http.MethodPost, true},
		{"warehouse read", claims{Role: "operator", Permissions: []string{"fulfillment:warehouse:read"}}, http.MethodGet, true},
		{"warehouse write", claims{Role: "supervisor", Permissions: []string{"fulfillment:warehouse:write"}}, http.MethodPost, true},
		{"generic fulfillment permission denied", claims{Role: "seller", Permissions: []string{"/api/v1/fulfillments:write"}}, http.MethodPost, false},
		{"read cannot mutate", claims{Role: "operator", Permissions: []string{"fulfillment:warehouse:read"}}, http.MethodPost, false},
	}
	for _, tc := range cases {
		t.Run(tc.name, func(t *testing.T) {
			if got := warehouseAllowed(tc.c, tc.method); got != tc.want {
				t.Fatalf("got %v want %v", got, tc.want)
			}
		})
	}
}

func TestMetricsEndpointExposesRequestCounters(t *testing.T) {
	g := New(Config{JWTSecret: []byte("01234567890123456789012345678901")})
	unknown := httptest.NewRecorder()
	g.ServeHTTP(unknown, httptest.NewRequest(http.MethodGet, "/unknown", nil))
	if unknown.Code != http.StatusNotFound {
		t.Fatalf("expected 404, got %d", unknown.Code)
	}
	metrics := httptest.NewRecorder()
	g.MetricsHandler().ServeHTTP(metrics, httptest.NewRequest(http.MethodGet, "/metrics", nil))
	body := metrics.Body.String()
	if metrics.Code != http.StatusOK || !strings.Contains(body, "alibozar_gateway_requests_total") || !strings.Contains(body, `route="unmatched"`) {
		t.Fatalf("metrics endpoint missing request counter: status=%d body=%s", metrics.Code, body)
	}
}

func TestSanitizeUntrustedIdentityAndForwardingHeaders(t *testing.T) {
	h := make(http.Header)
	for _, key := range []string{
		"X-Authenticated-User", "X-Authenticated-Role", "X-Authenticated-Permissions",
		"X-Buyer-ID", "X-Real-IP", "X-Forwarded-For", "X-Forwarded-Host",
		"X-Forwarded-Proto", "X-Forwarded-Port", "Forwarded",
	} {
		h.Set(key, "attacker-controlled")
	}
	h.Set("Authorization", "Bearer signed-token")
	sanitizeUntrustedHeaders(h)
	for _, key := range []string{
		"X-Authenticated-User", "X-Authenticated-Role", "X-Authenticated-Permissions",
		"X-Buyer-ID", "X-Real-IP", "X-Forwarded-For", "X-Forwarded-Host",
		"X-Forwarded-Proto", "X-Forwarded-Port", "Forwarded",
	} {
		if got := h.Get(key); got != "" {
			t.Errorf("untrusted header %s survived sanitization: %q", key, got)
		}
	}
	if got := h.Get("Authorization"); got != "Bearer signed-token" {
		t.Fatalf("authorization header should be retained for upstream verification, got %q", got)
	}
}

func TestSanitizeUntrustedHeadersIsCaseInsensitive(t *testing.T) {
	h := make(http.Header)
	h["X-Authenticated-User"] = []string{"spoofed"}
	h["X-Forwarded-For"] = []string{"203.0.113.9"}
	sanitizeUntrustedHeaders(h)
	if h.Get("X-Authenticated-User") != "" || h.Get("X-Forwarded-For") != "" {
		t.Fatal("spoofed headers were not removed")
	}
}

func TestIdentityAuthRouteIsRegistered(t *testing.T) {
	for _, path := range []string{"/api/v1/auth/register", "/api/v1/auth/login", "/api/v1/auth/refresh", "/api/v1/auth/me"} {
		prefix, target := matchRoute(path)
		if prefix != "/api/v1/auth" || target != "http://identity-api:8095" {
			t.Fatalf("identity route %s => prefix=%q target=%q", path, prefix, target)
		}
	}
}

func TestMTLSFrontendURLMapsAPIServiceToPrivateTLSFrontend(t *testing.T) {
	cases := []struct{ input, want string }{
		{"http://identity-api:8095", "https://identity-mtls:8443"},
		{"http://wms-api:8085", "https://wms-mtls:8443"},
		{"http://saga-orchestrator-api:8088", "https://saga-orchestrator-mtls:8443"},
	}
	for _, tc := range cases {
		u, err := url.Parse(tc.input)
		if err != nil { t.Fatal(err) }
		got := mTLSFrontendURL(u).String()
		if got != tc.want { t.Fatalf("mTLS URL = %q, want %q", got, tc.want) }
	}
}

func TestSanitizeUntrustedCartOwnerHeaders(t *testing.T) {
 h:=http.Header{}
 h.Set("X-Cart-Owner-Type","USER")
 h.Set("X-Cart-Owner-Id","victim-user")
 sanitizeUntrustedHeaders(h)
 if h.Get("X-Cart-Owner-Type")!="" || h.Get("X-Cart-Owner-Id")!="" { t.Fatal("untrusted cart owner headers were not removed") }
}
