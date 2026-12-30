package main

import (
	"log"
	"net/http"
	"os"
	"strconv"
	"strings"
	"time"

	gw "alibozar-api-gateway/internal/gateway"
)

func main() {
	secret := os.Getenv("JWT_SECRET")
	if len(secret) < 32 {
		log.Fatal("JWT_SECRET must contain at least 32 characters")
	}
	rate := 120
	if raw := strings.TrimSpace(os.Getenv("RATE_LIMIT_PER_MINUTE")); raw != "" {
		if parsed, err := strconv.Atoi(raw); err == nil && parsed >= 1 && parsed <= 10000 {
			rate = parsed
		} else {
			log.Fatal("RATE_LIMIT_PER_MINUTE must be an integer from 1 to 10000")
		}
	}
	cfg := gw.Config{
		JWTSecret:     []byte(secret),
		Issuer:        os.Getenv("JWT_ISSUER"),
		Audience:      os.Getenv("JWT_AUDIENCE"),
		TrustProxy:    strings.EqualFold(os.Getenv("TRUST_PROXY"), "true"),
		RatePerMinute: rate,
	}
	if strings.EqualFold(os.Getenv("UPSTREAM_MTLS_ENABLED"), "true") {
		upstreamTLS, err := gw.LoadMTLSClientConfig(os.Getenv("UPSTREAM_MTLS_CERT_FILE"), os.Getenv("UPSTREAM_MTLS_KEY_FILE"), os.Getenv("UPSTREAM_MTLS_CA_FILE"))
		if err != nil {
			log.Fatalf("upstream mTLS configuration invalid: %v", err)
		}
		cfg.UpstreamMTLS = true
		cfg.UpstreamTLS = upstreamTLS
	}
	if cfg.Issuer == "" {
		cfg.Issuer = "alibozar-identity"
	}
	if cfg.Audience == "" {
		cfg.Audience = "alibozar-api"
	}
	handler := gw.New(cfg)
	metricsSrv := &http.Server{Addr: ":9091", Handler: handler.MetricsHandler(), ReadHeaderTimeout: 5 * time.Second, ReadTimeout: 10 * time.Second, WriteTimeout: 10 * time.Second, IdleTimeout: 30 * time.Second}
	go func() {
		log.Printf("ALIBOZAR internal metrics listener on %s", metricsSrv.Addr)
		if err := metricsSrv.ListenAndServe(); err != nil && err != http.ErrServerClosed {
			log.Printf("metrics listener stopped: %v", err)
		}
	}()
	srv := &http.Server{Addr: ":8000", Handler: handler, ReadHeaderTimeout: 5 * time.Second, ReadTimeout: 15 * time.Second, WriteTimeout: 30 * time.Second, IdleTimeout: 60 * time.Second}
	if strings.EqualFold(os.Getenv("DISABLE_HTTP_LISTENER"), "true") {
		log.Printf("ALIBOZAR plaintext HTTP listener disabled")
	} else {
		go func() {
			log.Printf("ALIBOZAR API Gateway plaintext listener on %s", srv.Addr)
			if err := srv.ListenAndServe(); err != nil && err != http.ErrServerClosed {
				log.Fatalf("HTTP listener stopped: %v", err)
			}
		}()
	}
	mtlsAddr := strings.TrimSpace(os.Getenv("MTLS_LISTEN_ADDR"))
	if mtlsAddr != "" {
		tlsConfig, err := gw.LoadMTLSServerConfig(os.Getenv("MTLS_CERT_FILE"), os.Getenv("MTLS_KEY_FILE"), os.Getenv("MTLS_CLIENT_CA_FILE"))
		if err != nil {
			log.Fatalf("mTLS configuration invalid: %v", err)
		}
		mtlsServer := &http.Server{Addr: mtlsAddr, Handler: handler, TLSConfig: tlsConfig, ReadHeaderTimeout: 5 * time.Second, ReadTimeout: 15 * time.Second, WriteTimeout: 30 * time.Second, IdleTimeout: 60 * time.Second}
		log.Printf("ALIBOZAR API Gateway mTLS listener on %s (TLS 1.3; client certificate required)", mtlsAddr)
		if err := mtlsServer.ListenAndServeTLS("", ""); err != nil && err != http.ErrServerClosed {
			log.Fatalf("mTLS listener stopped: %v", err)
		}
		return
	}
	if strings.EqualFold(os.Getenv("DISABLE_HTTP_LISTENER"), "true") {
		log.Fatal("no API listener configured: set MTLS_LISTEN_ADDR or enable HTTP")
	}
	select {}
}
