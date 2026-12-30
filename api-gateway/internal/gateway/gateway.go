package gateway

import (
	"crypto/hmac"
	"crypto/sha256"
	"crypto/tls"
	"encoding/base64"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/http/httputil"
	"net/url"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"
)

type Config struct {
	JWTSecret        []byte
	Issuer, Audience string
	TrustProxy       bool
	RatePerMinute    int
	UpstreamMTLS     bool
	UpstreamTLS      *tls.Config
}
type claims struct {
	Sub         string   `json:"sub"`
	Role        string   `json:"role"`
	Permissions []string `json:"permissions"`
	Iss         string   `json:"iss"`
	Aud         any      `json:"aud"`
	Exp         int64    `json:"exp"`
	Nbf         int64    `json:"nbf"`
}
type bucket struct {
	count int
	reset time.Time
}
type Gateway struct {
	cfg       Config
	client    *http.Client
	mu        sync.Mutex
	limits    map[string]bucket
	metricsMu sync.Mutex
	requests  map[string]uint64
	durations map[string][]uint64
}

var routes = map[string]string{
	"/api/v1/auth":                "http://identity-api:8095",
	"/api/v1/wms":                 "http://wms-api:8085",
	"/api/v1/orders":              "http://order-api:8086",
	"/api/v1/payments":            "http://payment-api:8087",
	"/api/v1/sagas":               "http://saga-orchestrator-api:8088",
	"/api/v1/fulfillments":        "http://fulfillment-api:8089",
	"/api/v1/products":            "http://catalog-api:8090",
	"/api/v1/search":              "http://search-api:8091",
	"/api/v1/prices":              "http://pricing-api:8092",
	"/api/v1/quotes":              "http://pricing-api:8092",
	"/api/v1/cart":                "http://cart-api:8093",
	"/api/v1/checkouts":           "http://checkout-api:8094",
	"/api/v1/sellers":             "http://seller-api:8096",
	"/api/v1/finance":             "http://seller-finance-api:8097",
	"/api/v1/admin/finance":       "http://seller-finance-api:8097",
	"/api/v1/customers":           "http://customer-api:8098",
	"/api/v1/support":             "http://customer-api:8098",
	"/api/v1/admin/customers":     "http://customer-api:8098",
	"/api/v1/notifications":       "http://notification-api:8099",
	"/api/v1/admin/notifications": "http://notification-api:8099",
	"/api/v1/media":               "http://media-api:8100",
	"/api/v1/reviews":             "http://review-api:8101",
	"/api/v1/admin/reviews":       "http://review-api:8101",
	"/api/v1/product-reviews":     "http://review-api:8101",
	"/api/v1/seller-ratings":      "http://review-api:8101",
	"/api/v1/promotions":          "http://promotion-api:8102",
	"/api/v1/admin/promotions":    "http://promotion-api:8102",
	"/api/v1/returns":             "http://returns-api:8103",
	"/api/v1/admin/returns":       "http://returns-api:8103",
	"/api/v1/admin/refunds":       "http://returns-api:8103",
	"/api/v1/shipping":            "http://shipping-api:8104",
	"/api/v1/admin/shipping":      "http://shipping-api:8104",
	"/api/v1/admin/analytics":     "http://analytics-api:8105",
}

func mTLSFrontendURL(base *url.URL) *url.URL {
	upstream := *base
	upstream.Scheme = "https"
	host := upstream.Hostname()
	if strings.HasSuffix(host, "-api") {
		host = strings.TrimSuffix(host, "-api") + "-mtls"
	}
	upstream.Host = net.JoinHostPort(host, "8443")
	return &upstream
}

func New(c Config) *Gateway {
	if c.RatePerMinute <= 0 {
		c.RatePerMinute = 120
	}
	client := &http.Client{Timeout: 25 * time.Second}
	if c.UpstreamMTLS {
		client.Transport = &http.Transport{TLSClientConfig: c.UpstreamTLS, MaxIdleConns: 100, MaxIdleConnsPerHost: 20, IdleConnTimeout: 90 * time.Second, TLSHandshakeTimeout: 5 * time.Second, ExpectContinueTimeout: time.Second}
	}
	return &Gateway{cfg: c, client: client, limits: make(map[string]bucket), requests: make(map[string]uint64), durations: make(map[string][]uint64)}
}

type metricsResponseWriter struct {
	http.ResponseWriter
	status int
}

func (w *metricsResponseWriter) WriteHeader(code int) {
	if w.status != 0 {
		return
	}
	w.status = code
	w.ResponseWriter.WriteHeader(code)
}
func (w *metricsResponseWriter) Write(p []byte) (int, error) {
	if w.status == 0 {
		w.WriteHeader(http.StatusOK)
	}
	return w.ResponseWriter.Write(p)
}
func (g *Gateway) ServeHTTP(w http.ResponseWriter, r *http.Request) {
	start := time.Now()
	mw := &metricsResponseWriter{ResponseWriter: w}
	g.serveHTTP(mw, r)
	if mw.status == 0 {
		mw.status = http.StatusOK
	}
	prefix, _ := matchRoute(r.URL.Path)
	if prefix == "" {
		prefix = "unmatched"
	}
	method := r.Method
	if method == "" {
		method = "OTHER"
	}
	key := prefix + "|" + method + "|" + strconv.Itoa(mw.status)
	elapsed := uint64(time.Since(start).Milliseconds())
	g.metricsMu.Lock()
	g.requests[key]++
	g.durations[prefix+"|"+method] = append(g.durations[prefix+"|"+method], elapsed)
	if len(g.durations[prefix+"|"+method]) > 2048 {
		g.durations[prefix+"|"+method] = g.durations[prefix+"|"+method][len(g.durations[prefix+"|"+method])-2048:]
	}
	g.metricsMu.Unlock()
}
func (g *Gateway) MetricsHandler() http.Handler {
	return http.HandlerFunc(g.serveMetrics)
}
func (g *Gateway) serveMetrics(w http.ResponseWriter, r *http.Request) {
	g.metricsMu.Lock()
	defer g.metricsMu.Unlock()
	w.Header().Set("Content-Type", "text/plain; version=0.0.4; charset=utf-8")
	keys := make([]string, 0, len(g.requests))
	for k := range g.requests {
		keys = append(keys, k)
	}
	sort.Strings(keys)
	_, _ = io.WriteString(w, "# HELP alibozar_gateway_requests_total Total HTTP requests handled by API Gateway.\n# TYPE alibozar_gateway_requests_total counter\n")
	for _, k := range keys {
		parts := strings.Split(k, "|")
		if len(parts) != 3 {
			continue
		}
		_, _ = fmt.Fprintf(w, "alibozar_gateway_requests_total{route=%q,method=%q,status=%q} %d\n", parts[0], parts[1], parts[2], g.requests[k])
	}
	_, _ = io.WriteString(w, "# HELP alibozar_gateway_request_duration_milliseconds Recent request duration samples in milliseconds.\n# TYPE alibozar_gateway_request_duration_milliseconds summary\n")
	dkeys := make([]string, 0, len(g.durations))
	for k := range g.durations {
		dkeys = append(dkeys, k)
	}
	sort.Strings(dkeys)
	for _, k := range dkeys {
		parts := strings.Split(k, "|")
		if len(parts) != 2 {
			continue
		}
		samples := g.durations[k]
		if len(samples) == 0 {
			continue
		}
		var total uint64
		for _, v := range samples {
			total += v
		}
		_, _ = fmt.Fprintf(w, "alibozar_gateway_request_duration_milliseconds_sum{route=%q,method=%q} %d\n", parts[0], parts[1], total)
		_, _ = fmt.Fprintf(w, "alibozar_gateway_request_duration_milliseconds_count{route=%q,method=%q} %d\n", parts[0], parts[1], len(samples))
	}
}
func (g *Gateway) serveHTTP(w http.ResponseWriter, r *http.Request) {
	rid := strings.TrimSpace(r.Header.Get("X-Request-ID"))
	if rid == "" || len(rid) > 100 || strings.ContainsAny(rid, "\r\n") {
		rid = randomID()
	}
	w.Header().Set("X-Request-ID", rid)
	w.Header().Set("X-Content-Type-Options", "nosniff")
	w.Header().Set("X-Frame-Options", "DENY")
	w.Header().Set("Referrer-Policy", "no-referrer")
	w.Header().Set("Cache-Control", "no-store")
	w.Header().Set("Content-Security-Policy", "default-src 'none'; frame-ancestors 'none'")
	if r.Method == http.MethodOptions {
		w.WriteHeader(http.StatusNoContent)
		return
	}
	if r.URL.Path == "/health" || r.URL.Path == "/readyz" {
		w.Header().Set("Content-Type", "application/json; charset=utf-8")
		w.WriteHeader(http.StatusOK)
		_, _ = w.Write([]byte(`{"status":"ok","service":"api-gateway"}`))
		return
	}
	// Bound inbound payloads before reverse-proxying to any microservice.
	const maxRequestBody = 10 << 20
	if r.ContentLength > maxRequestBody {
		http.Error(w, `{"error":"request_body_too_large"}`, http.StatusRequestEntityTooLarge)
		return
	}
	if r.Body != nil {
		r.Body = http.MaxBytesReader(w, r.Body, maxRequestBody)
	}
	prefix, target := matchRoute(r.URL.Path)
	if target == "" {
		http.Error(w, `{"error":"route_not_found"}`, http.StatusNotFound)
		return
	}
	publicAuth := prefix == "/api/v1/auth" && (r.URL.Path == "/api/v1/auth/register" || r.URL.Path == "/api/v1/auth/login" || r.URL.Path == "/api/v1/auth/refresh")
	var claims claims
	if !publicAuth {
		var err error
		claims, err = g.authenticate(r)
		if err != nil {
			http.Error(w, `{"error":"unauthorized"}`, http.StatusUnauthorized)
			return
		}
	}
	if !g.allow(g.clientIP(r), time.Now()) {
		http.Error(w, `{"error":"rate_limit_exceeded"}`, http.StatusTooManyRequests)
		return
	}
	if !publicAuth && !allowed(claims, prefix, r.Method) {
		http.Error(w, `{"error":"forbidden"}`, http.StatusForbidden)
		return
	}
	// Warehouse workforce and operational endpoints require an explicit warehouse permission.
	if strings.HasPrefix(r.URL.Path, "/api/v1/fulfillments/warehouse") && !warehouseAllowed(claims, r.Method) {
		http.Error(w, `{"error":"warehouse_permission_required"}`, http.StatusForbidden)
		return
	}

	base, _ := url.Parse(target)
	if g.cfg.UpstreamMTLS {
		base = mTLSFrontendURL(base)
	}
	proxy := httputil.NewSingleHostReverseProxy(base)
	proxy.Transport = g.client.Transport
	original := proxy.Director
	proxy.Director = func(req *http.Request) {
		original(req)
		// Never trust identity or forwarding metadata supplied by an external client.
		// ReverseProxy may append forwarding information after Director returns, so
		// clear all client-provided variants before setting gateway-owned values.
		sanitizeUntrustedHeaders(req.Header)
		suffix := strings.TrimPrefix(r.URL.Path, prefix)
		req.URL.Path = strings.TrimRight(base.Path, "/") + "/" + strings.TrimLeft(suffix, "/")
		if suffix == "" {
			req.URL.Path = strings.TrimRight(base.Path, "/")
		}
		if prefix == "/api/v1/auth" {
			req.URL.Path = "/v1/auth" + suffix
		}
		if prefix == "/api/v1/orders" {
			req.URL.Path = "/v1/orders" + suffix
		}
		if prefix == "/api/v1/fulfillments" {
			req.URL.Path = "/v1/fulfillments" + suffix
		}
		if prefix == "/api/v1/checkouts" {
			req.URL.Path = "/v1/checkouts" + suffix
			req.Header.Set("X-Cart-Owner-Type", "USER")
            req.Header.Set("X-Cart-Owner-Id", claims.Sub)
		}
		if prefix == "/api/v1/products" {
			req.URL.Path = "/v1/products" + suffix
		}
		if prefix == "/api/v1/sellers" {
			req.URL.Path = "/v1" + suffix
		}
		if prefix == "/api/v1/admin/finance" {
			req.URL.Path = "/v1/admin/finance" + suffix
		}
		if prefix == "/api/v1/admin/shipping" {
			req.URL.Path = "/v1/admin/shipping" + suffix
		}
		if prefix == "/api/v1/admin/analytics" {
			req.URL.Path = "/v1/admin/analytics" + suffix
		}
		if prefix == "/api/v1/customers" || prefix == "/api/v1/support" {
			req.URL.Path = "/v1" + suffix
		}
		if prefix == "/api/v1/admin/customers" {
			req.URL.Path = "/v1/admin/customers" + suffix
		}
		if prefix == "/api/v1/notifications" {
			req.URL.Path = "/v1/notifications" + suffix
		}
		if prefix == "/api/v1/admin/notifications" {
			req.URL.Path = "/v1/admin/notifications" + suffix
		}
		if prefix == "/api/v1/media" {
			req.URL.Path = "/v1/media" + suffix
		}
		if prefix == "/api/v1/reviews" {
			req.URL.Path = "/v1/reviews" + suffix
		}
		if prefix == "/api/v1/admin/reviews" {
			req.URL.Path = "/v1/admin/reviews" + suffix
		}
		if prefix == "/api/v1/product-reviews" {
			req.URL.Path = "/v1" + suffix
		}
		if prefix == "/api/v1/seller-ratings" {
			req.URL.Path = "/v1" + suffix
		}
		if prefix == "/api/v1/promotions" {
			req.URL.Path = "/v1/promotions" + suffix
		}
		if prefix == "/api/v1/admin/promotions" {
			req.URL.Path = "/v1/admin/promotions" + suffix
		}
		if prefix == "/api/v1/returns" {
			req.URL.Path = "/v1/returns" + suffix
		}
		if prefix == "/api/v1/admin/returns" {
			req.URL.Path = "/v1/admin/returns" + suffix
		}
		if prefix == "/api/v1/admin/refunds" {
			req.URL.Path = "/v1/admin/refunds" + suffix
		}
		req.Host = base.Host
		// Forward the bearer token to protected upstream services for independent verification.
		// Public auth endpoints do not require a bearer token.
		req.Header.Set("X-Request-ID", rid)
		if !publicAuth {
			req.Header.Set("X-Authenticated-User", claims.Sub)
			req.Header.Set("X-Authenticated-Role", claims.Role)
		}
		req.Header.Set("X-Forwarded-Proto", "http")
	}
	proxy.ErrorHandler = func(rw http.ResponseWriter, _ *http.Request, e error) {
		http.Error(rw, `{"error":"upstream_unavailable","request_id":"`+rid+`"}`, http.StatusBadGateway)
	}
	proxy.ServeHTTP(w, r)
}

// sanitizeUntrustedHeaders removes headers that could let a caller impersonate
// an authenticated principal or influence proxy/client identity metadata.
func sanitizeUntrustedHeaders(h http.Header) {
	for _, key := range []string{
		"X-Authenticated-User", "X-Authenticated-Role", "X-Authenticated-Permissions",
		"X-Buyer-ID", "X-Cart-Owner-Type", "X-Cart-Owner-Id", "X-Real-IP", "X-Forwarded-For", "X-Forwarded-Host",
		"X-Forwarded-Proto", "X-Forwarded-Port", "Forwarded",
	} {
		h.Del(key)
	}
}

func matchRoute(path string) (string, string) {
	best := ""
	for p := range routes {
		if path == p || strings.HasPrefix(path, p+"/") {
			if len(p) > len(best) {
				best = p
			}
		}
	}
	return best, routes[best]
}
func (g *Gateway) authenticate(r *http.Request) (claims, error) {
	var c claims
	h := r.Header.Get("Authorization")
	if !strings.HasPrefix(h, "Bearer ") {
		return c, errors.New("missing bearer token")
	}
	parts := strings.Split(strings.TrimSpace(strings.TrimPrefix(h, "Bearer ")), ".")
	if len(parts) != 3 {
		return c, errors.New("malformed token")
	}
	sig, err := base64.RawURLEncoding.DecodeString(parts[2])
	if err != nil {
		return c, err
	}
	mac := hmac.New(sha256.New, g.cfg.JWTSecret)
	mac.Write([]byte(parts[0] + "." + parts[1]))
	if !hmac.Equal(sig, mac.Sum(nil)) {
		return c, errors.New("bad signature")
	}
	headBytes, err := base64.RawURLEncoding.DecodeString(parts[0])
	if err != nil {
		return c, err
	}
	var head map[string]any
	if json.Unmarshal(headBytes, &head) != nil || head["alg"] != "HS256" || head["typ"] != "JWT" {
		return c, errors.New("unsupported jwt header")
	}
	body, err := base64.RawURLEncoding.DecodeString(parts[1])
	if err != nil {
		return c, err
	}
	if json.Unmarshal(body, &c) != nil {
		return c, errors.New("bad claims")
	}
	now := time.Now().Unix()
	if c.Sub == "" || c.Exp <= now || (c.Nbf > 0 && c.Nbf > now) || c.Iss != g.cfg.Issuer || !audienceOK(c.Aud, g.cfg.Audience) {
		return c, errors.New("invalid claims")
	}
	return c, nil
}
func audienceOK(a any, want string) bool {
	switch v := a.(type) {
	case string:
		return v == want
	case []any:
		for _, x := range v {
			if x == want {
				return true
			}
		}
	}
	return false
}
func allowed(c claims, prefix, method string) bool {
	if prefix == "/api/v1/auth" {
		return true
	}
	if c.Role == "admin" {
		return true
	}
	need := "read"
	if method != "GET" && method != "HEAD" {
		need = "write"
	}
	for _, p := range c.Permissions {
		if p == "*" || p == prefix+":*" || p == prefix+":"+need {
			return true
		}
	}
	return false
}
func warehouseAllowed(c claims, method string) bool {
	if c.Role == "admin" {
		return true
	}
	need := "read"
	if method != http.MethodGet && method != http.MethodHead {
		need = "write"
	}
	for _, p := range c.Permissions {
		if p == "*" || p == "fulfillment:warehouse:*" || p == "fulfillment:warehouse:"+need || p == "warehouse:"+need {
			return true
		}
	}
	return false
}

func (g *Gateway) allow(ip string, now time.Time) bool {
	g.mu.Lock()
	defer g.mu.Unlock()
	b := g.limits[ip]
	if b.reset.IsZero() || now.After(b.reset) {
		b = bucket{reset: now.Add(time.Minute)}
	}
	b.count++
	g.limits[ip] = b
	// Keep the in-memory limiter bounded on long-lived instances.
	if len(g.limits) > 10000 {
		for key, value := range g.limits {
			if now.After(value.reset) {
				delete(g.limits, key)
			}
		}
	}
	return b.count <= g.cfg.RatePerMinute
}
func (g *Gateway) clientIP(r *http.Request) string {
	if g.cfg.TrustProxy {
		if x := strings.TrimSpace(strings.Split(r.Header.Get("X-Forwarded-For"), ",")[0]); net.ParseIP(x) != nil {
			return x
		}
	}
	host, _, err := net.SplitHostPort(r.RemoteAddr)
	if err == nil {
		return host
	}
	return r.RemoteAddr
}
func randomID() string { return strconv.FormatInt(time.Now().UnixNano(), 36) }

var _ = fmt.Sprintf
var _ = io.Discard
