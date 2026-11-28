package kmw

import (
	"encoding/base64"
	"strings"
)

// EnterpriseAuth is alternative authentication for enterprise customers:
// [BasicAuth] or [BearerAuth]. Everyone else authenticates with an API key.
//
// The API documents both schemes as "currently for internal and enterprise
// use only". Use them only if Meteologix told you to.
type EnterpriseAuth interface {
	credentials() (credentials, error)
}

// BasicAuth is HTTP Basic authentication. Enterprise only, see
// [EnterpriseAuth].
type BasicAuth struct {
	// Username must not be empty and must not contain a colon (RFC 7617).
	Username string
	Password string
}

// BearerAuth is HTTP Bearer authentication with a token issued by
// Meteologix, sent as "Authorization: Bearer <token>". Enterprise only, see
// [EnterpriseAuth].
type BearerAuth struct {
	// Token must not be empty and must consist of visible ASCII characters.
	// Surrounding whitespace is removed.
	Token string
}

// credentials is the header that carries the credentials.
type credentials struct {
	header string
	value  string
}

func (a BasicAuth) credentials() (credentials, error) {
	if strings.TrimSpace(a.Username) == "" {
		return credentials{}, invalidArgument("BasicAuth.Username must be a non-empty string")
	}
	if strings.Contains(a.Username, ":") {
		return credentials{}, invalidArgument("BasicAuth.Username must not contain a colon")
	}
	token := base64.StdEncoding.EncodeToString([]byte(a.Username + ":" + a.Password))
	return credentials{header: "Authorization", value: "Basic " + token}, nil
}

func (a BearerAuth) credentials() (credentials, error) {
	token := strings.TrimSpace(a.Token)
	if token == "" {
		return credentials{}, invalidArgument("BearerAuth.Token must be a non-empty string")
	}
	for i := 0; i < len(token); i++ {
		if c := token[i]; c < 0x21 || c > 0x7e {
			return credentials{}, invalidArgument("BearerAuth.Token must not contain whitespace or non-ASCII characters")
		}
	}
	return credentials{header: "Authorization", value: "Bearer " + token}, nil
}

// resolveCredentials turns the client options into the header to send.
// Error messages never contain the credentials.
func resolveCredentials(apiKey string, auth EnterpriseAuth, authSet bool, envAPIKey func() string) (*credentials, error) {
	key := strings.TrimSpace(apiKey)
	if !authSet {
		if key == "" {
			key = strings.TrimSpace(envAPIKey())
		}
		if key == "" {
			return nil, nil
		}
		return &credentials{header: "X-API-Key", value: key}, nil
	}
	if key != "" {
		return nil, invalidArgument("pass either an API key or enterprise auth, not both")
	}
	switch a := auth.(type) {
	case nil:
		return nil, invalidArgument("enterprise auth must be a BasicAuth or a BearerAuth")
	case *BasicAuth:
		if a == nil {
			return nil, invalidArgument("enterprise auth must be a BasicAuth or a BearerAuth")
		}
	case *BearerAuth:
		if a == nil {
			return nil, invalidArgument("enterprise auth must be a BasicAuth or a BearerAuth")
		}
	}
	c, err := auth.credentials()
	if err != nil {
		return nil, err
	}
	return &c, nil
}
