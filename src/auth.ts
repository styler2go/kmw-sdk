/**
 * HTTP Basic authentication. **Enterprise only**: the API documents it as
 * "currently for internal and enterprise use only". Use it only if Meteologix
 * told you to.
 */
export interface BasicAuth {
  readonly type: "basic";
  /** User name. Must not contain a colon (RFC 7617). */
  readonly username: string;
  readonly password: string;
}

/**
 * HTTP Bearer authentication with a token issued by Meteologix. **Enterprise
 * only**: the API documents it as "currently for internal and enterprise use
 * only". Use it only if Meteologix told you to.
 */
export interface BearerAuth {
  readonly type: "bearer";
  /** The token, sent as `Authorization: Bearer <token>`. */
  readonly token: string;
}

/**
 * Alternative authentication for enterprise customers. Everyone else
 * authenticates with an API key.
 */
export type EnterpriseAuth = BasicAuth | BearerAuth;

/**
 * The header that carries the credentials.
 * @internal
 */
export interface Credentials {
  readonly header: "X-API-Key" | "Authorization";
  readonly value: string;
}

const base64Utf8 = (text: string): string =>
  btoa(Array.from(new TextEncoder().encode(text), (byte) => String.fromCharCode(byte)).join(""));

const nonEmptyString = (value: unknown, name: string): string => {
  if (typeof value !== "string" || value.trim() === "") {
    throw new TypeError(`${name} must be a non-empty string`);
  }
  return value;
};

/**
 * Turns the client options into the header to send. Error messages never
 * contain the credentials.
 * @internal
 */
export function resolveCredentials(
  apiKey: string | undefined,
  auth: EnterpriseAuth | undefined,
  envApiKey: () => string | undefined,
): Credentials | undefined {
  const key = apiKey?.trim();
  if (auth === undefined) {
    const resolved = key || envApiKey();
    return resolved ? { header: "X-API-Key", value: resolved } : undefined;
  }
  if (key) throw new TypeError("Pass either `apiKey` or `auth`, not both");
  if (typeof auth !== "object" || auth === null) {
    throw new TypeError("auth must be an object");
  }
  switch (auth.type) {
    case "basic": {
      const username = nonEmptyString(auth.username, "auth.username");
      if (username.includes(":")) throw new TypeError("auth.username must not contain a colon");
      if (typeof auth.password !== "string") throw new TypeError("auth.password must be a string");
      return {
        header: "Authorization",
        value: `Basic ${base64Utf8(`${username}:${auth.password}`)}`,
      };
    }
    case "bearer": {
      const token = nonEmptyString(auth.token, "auth.token").trim();
      if (!/^[\x21-\x7e]+$/.test(token)) {
        throw new TypeError("auth.token must not contain whitespace or non-ASCII characters");
      }
      return { header: "Authorization", value: `Bearer ${token}` };
    }
    default:
      throw new TypeError(
        `auth.type must be "basic" or "bearer", got ${String((auth as { type?: unknown }).type)}`,
      );
  }
}
