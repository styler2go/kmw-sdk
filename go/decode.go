package kmw

// This file turns API responses into the typed results. The API serializes
// some collections as JSON arrays and others as objects keyed by index or
// name (depending on the data), sends some numbers as strings and leaves out
// fields at will. The decoder evens that out, following the rules of the
// TypeScript SDK:
//
//   - A slice accepts an array, or an object whose values become the elements
//     (in JavaScript's Object.values order). Anything else gives an empty,
//     non-nil slice.
//   - A map accepts an object, or an array of objects keyed by their "name".
//     Anything else gives an empty, non-nil map.
//   - Number fields accept numbers and numeric strings. A pointer to a number
//     is nil if the value is null or not numeric.
//   - String fields accept strings and numbers.
//   - Fields of type any receive plain values (numbers as float64).

import (
	"bytes"
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"math"
	"reflect"
	"slices"
	"strconv"
	"strings"
	"sync"
)

// jsonObject is a JSON object that remembers the order of its keys.
type jsonObject struct {
	keys   []string
	values map[string]any
}

// isArrayIndex reports whether key is a canonical array index, which
// JavaScript enumerates before all other keys.
func isArrayIndex(key string) bool {
	if key == "0" {
		return true
	}
	if key == "" || key[0] < '1' || key[0] > '9' || len(key) > 10 {
		return false
	}
	n, err := strconv.ParseUint(key, 10, 64)
	return err == nil && n < math.MaxUint32
}

// orderedKeys returns the keys in JavaScript property order: array indices
// ascending, then the other keys in insertion order.
func (o *jsonObject) orderedKeys() []string {
	var indices, names []string
	for _, k := range o.keys {
		if isArrayIndex(k) {
			indices = append(indices, k)
		} else {
			names = append(names, k)
		}
	}
	slices.SortFunc(indices, func(a, b string) int {
		if len(a) != len(b) {
			return len(a) - len(b)
		}
		return strings.Compare(a, b)
	})
	return append(indices, names...)
}

// jsValues returns the values like JavaScript's Object.values.
func (o *jsonObject) jsValues() []any {
	keys := o.orderedKeys()
	values := make([]any, len(keys))
	for i, k := range keys {
		values[i] = o.values[k]
	}
	return values
}

// parseJSON parses a document into nil, bool, json.Number, string, []any
// and *jsonObject values.
func parseJSON(data []byte) (any, error) {
	dec := json.NewDecoder(bytes.NewReader(data))
	dec.UseNumber()
	v, err := parseValue(dec)
	if err != nil {
		return nil, err
	}
	if _, err := dec.Token(); !errors.Is(err, io.EOF) {
		return nil, errors.New("unexpected data after the JSON value")
	}
	return v, nil
}

func parseValue(dec *json.Decoder) (any, error) {
	tok, err := dec.Token()
	if err != nil {
		return nil, err
	}
	delim, ok := tok.(json.Delim)
	if !ok {
		return tok, nil
	}
	switch delim {
	case '{':
		obj := &jsonObject{values: map[string]any{}}
		for dec.More() {
			keyTok, err := dec.Token()
			if err != nil {
				return nil, err
			}
			key, _ := keyTok.(string)
			value, err := parseValue(dec)
			if err != nil {
				return nil, err
			}
			if _, seen := obj.values[key]; !seen {
				obj.keys = append(obj.keys, key)
			}
			obj.values[key] = value
		}
		if _, err := dec.Token(); err != nil {
			return nil, err
		}
		return obj, nil
	case '[':
		arr := []any{}
		for dec.More() {
			value, err := parseValue(dec)
			if err != nil {
				return nil, err
			}
			arr = append(arr, value)
		}
		if _, err := dec.Token(); err != nil {
			return nil, err
		}
		return arr, nil
	}
	return nil, fmt.Errorf("unexpected delimiter %q", delim)
}

// encodeTree writes a parsed value back as JSON, keeping the key order.
func encodeTree(b *bytes.Buffer, v any) {
	switch t := v.(type) {
	case nil:
		b.WriteString("null")
	case bool:
		b.WriteString(strconv.FormatBool(t))
	case json.Number:
		b.WriteString(t.String())
	case string:
		s, _ := json.Marshal(t)
		b.Write(s)
	case []any:
		b.WriteByte('[')
		for i, item := range t {
			if i > 0 {
				b.WriteByte(',')
			}
			encodeTree(b, item)
		}
		b.WriteByte(']')
	case *jsonObject:
		b.WriteByte('{')
		for i, k := range t.keys {
			if i > 0 {
				b.WriteByte(',')
			}
			encodeTree(b, k)
			b.WriteByte(':')
			encodeTree(b, t.values[k])
		}
		b.WriteByte('}')
	}
}

// plain converts a parsed value to the types encoding/json uses for any:
// map[string]any, []any, float64, string, bool and nil.
func plain(v any) any {
	switch t := v.(type) {
	case json.Number:
		if f, err := t.Float64(); err == nil {
			return f
		}
		return t.String()
	case []any:
		out := make([]any, len(t))
		for i, item := range t {
			out[i] = plain(item)
		}
		return out
	case *jsonObject:
		out := make(map[string]any, len(t.keys))
		for _, k := range t.keys {
			out[k] = plain(t.values[k])
		}
		return out
	}
	return v
}

// toFloat converts a number or a numeric string, like JavaScript's Number()
// followed by a finiteness check.
func toFloat(v any) (float64, bool) {
	var s string
	switch t := v.(type) {
	case json.Number:
		s = t.String()
	case string:
		s = strings.TrimSpace(t)
		if s == "" || strings.ContainsAny(s, "_xXoObB") || strings.EqualFold(strings.TrimLeft(s, "+-"), "infinity") {
			return 0, false
		}
	case float64:
		return t, !math.IsNaN(t) && !math.IsInf(t, 0)
	default:
		return 0, false
	}
	f, err := strconv.ParseFloat(s, 64)
	if err != nil || math.IsNaN(f) || math.IsInf(f, 0) {
		return 0, false
	}
	return f, true
}

var unmarshalerType = reflect.TypeFor[json.Unmarshaler]()

type fieldInfo struct {
	name  string
	index []int
}

var fieldCache sync.Map // reflect.Type -> []fieldInfo

// fieldsOf returns the JSON fields of a struct type, including the fields of
// embedded structs. Direct fields win over promoted ones.
func fieldsOf(t reflect.Type) []fieldInfo {
	if cached, ok := fieldCache.Load(t); ok {
		return cached.([]fieldInfo)
	}
	var direct, promoted []fieldInfo
	for i := 0; i < t.NumField(); i++ {
		f := t.Field(i)
		tag := f.Tag.Get("json")
		if tag == "-" {
			continue
		}
		name, _, _ := strings.Cut(tag, ",")
		if f.Anonymous && name == "" && f.Type.Kind() == reflect.Struct {
			for _, inner := range fieldsOf(f.Type) {
				promoted = append(promoted, fieldInfo{name: inner.name, index: append([]int{i}, inner.index...)})
			}
			continue
		}
		if !f.IsExported() {
			continue
		}
		if name == "" {
			name = f.Name
		}
		direct = append(direct, fieldInfo{name: name, index: []int{i}})
	}
	fields := direct
	for _, p := range promoted {
		if !slices.ContainsFunc(fields, func(f fieldInfo) bool { return f.name == p.name }) {
			fields = append(fields, p)
		}
	}
	fieldCache.Store(t, fields)
	return fields
}

func isNumberKind(k reflect.Kind) bool {
	switch k {
	case reflect.Int, reflect.Int8, reflect.Int16, reflect.Int32, reflect.Int64,
		reflect.Uint, reflect.Uint8, reflect.Uint16, reflect.Uint32, reflect.Uint64,
		reflect.Float32, reflect.Float64:
		return true
	}
	return false
}

// assign stores a parsed value in dst, following the rules at the top of
// this file.
func assign(dst reflect.Value, v any) error {
	if dst.Kind() != reflect.Pointer && dst.CanAddr() && reflect.PointerTo(dst.Type()).Implements(unmarshalerType) {
		var b bytes.Buffer
		encodeTree(&b, v)
		return dst.Addr().Interface().(json.Unmarshaler).UnmarshalJSON(b.Bytes())
	}
	switch dst.Kind() {
	case reflect.Pointer:
		if v == nil {
			dst.SetZero()
			return nil
		}
		elem := reflect.New(dst.Type().Elem())
		switch k := elem.Elem().Kind(); {
		case isNumberKind(k):
			if _, ok := toFloat(v); !ok {
				dst.SetZero()
				return nil
			}
		case k == reflect.Bool:
			if _, ok := v.(bool); !ok {
				dst.SetZero()
				return nil
			}
		case k == reflect.String:
			switch v.(type) {
			case string, json.Number:
			default:
				dst.SetZero()
				return nil
			}
		}
		if err := assign(elem.Elem(), v); err != nil {
			return err
		}
		dst.Set(elem)
	case reflect.Interface:
		if v == nil {
			dst.SetZero()
		} else if dst.Type().NumMethod() == 0 {
			dst.Set(reflect.ValueOf(plain(v)))
		}
	case reflect.String:
		switch t := v.(type) {
		case string:
			dst.SetString(t)
		case json.Number:
			dst.SetString(t.String())
		}
	case reflect.Bool:
		if b, ok := v.(bool); ok {
			dst.SetBool(b)
		}
	case reflect.Int, reflect.Int8, reflect.Int16, reflect.Int32, reflect.Int64:
		if f, ok := toFloat(v); ok {
			dst.SetInt(int64(f))
		}
	case reflect.Uint, reflect.Uint8, reflect.Uint16, reflect.Uint32, reflect.Uint64:
		if f, ok := toFloat(v); ok && f >= 0 {
			dst.SetUint(uint64(f))
		}
	case reflect.Float32, reflect.Float64:
		if f, ok := toFloat(v); ok {
			dst.SetFloat(f)
		}
	case reflect.Slice:
		var items []any
		switch t := v.(type) {
		case []any:
			items = t
		case *jsonObject:
			items = t.jsValues()
		}
		s := reflect.MakeSlice(dst.Type(), len(items), len(items))
		for i, item := range items {
			if err := assign(s.Index(i), item); err != nil {
				return err
			}
		}
		dst.Set(s)
	case reflect.Map:
		if dst.Type().Key().Kind() != reflect.String {
			return fmt.Errorf("unsupported map key type %s", dst.Type().Key())
		}
		m := reflect.MakeMap(dst.Type())
		put := func(key string, value any) error {
			ev := reflect.New(dst.Type().Elem()).Elem()
			if err := assign(ev, value); err != nil {
				return err
			}
			m.SetMapIndex(reflect.ValueOf(key).Convert(dst.Type().Key()), ev)
			return nil
		}
		switch t := v.(type) {
		case *jsonObject:
			for _, k := range t.keys {
				if err := put(k, t.values[k]); err != nil {
					return err
				}
			}
		case []any:
			for _, item := range t {
				obj, ok := item.(*jsonObject)
				if !ok {
					continue
				}
				if name, ok := obj.values["name"].(string); ok {
					if err := put(name, obj); err != nil {
						return err
					}
				}
			}
		}
		dst.Set(m)
	case reflect.Struct:
		obj, ok := v.(*jsonObject)
		if !ok {
			// Still initialize collections, so they are never nil.
			obj = &jsonObject{values: map[string]any{}}
		}
		for _, f := range fieldsOf(dst.Type()) {
			field := dst.FieldByIndex(f.index)
			value, present := obj.values[f.name]
			if !present {
				// Absent collections become empty, everything else stays zero.
				switch field.Kind() {
				case reflect.Slice, reflect.Map, reflect.Struct:
					if reflect.PointerTo(field.Type()).Implements(unmarshalerType) {
						continue
					}
				default:
					continue
				}
			}
			if err := assign(field, value); err != nil {
				return err
			}
		}
	}
	return nil
}

// notJSON is the error for a 2xx body that is not valid JSON.
func notJSON(url string, err error) error {
	return &InvalidResponseError{Message: "GET " + url + " returned a body that is not valid JSON", Err: err}
}

// unexpected is the error for a response with an unexpected shape.
func unexpected(what, expected string) error {
	return &InvalidResponseError{Message: fmt.Sprintf("Unexpected %s response: expected %s", what, expected)}
}

// getRaw sends a request and returns the JSON body unchanged.
func (c *Client) getRaw(ctx context.Context, r request) (json.RawMessage, error) {
	body, err := c.get(ctx, r)
	if err != nil {
		return nil, err
	}
	if !json.Valid(body) {
		return nil, notJSON(c.url(r.path, r.query), nil)
	}
	return json.RawMessage(body), nil
}

// getTree sends a request and parses the JSON body.
func (c *Client) getTree(ctx context.Context, r request) (any, error) {
	body, err := c.get(ctx, r)
	if err != nil {
		return nil, err
	}
	v, err := parseJSON(body)
	if err != nil {
		return nil, notJSON(c.url(r.path, r.query), err)
	}
	return v, nil
}

// getObject sends a request, checks that the body is a JSON object and
// decodes it into dst.
func (c *Client) getObject(ctx context.Context, r request, what string, dst any) error {
	v, err := c.getTree(ctx, r)
	if err != nil {
		return err
	}
	obj, err := expectObject(v, what)
	if err != nil {
		return err
	}
	return decodeInto(obj, dst, what)
}

// getCollection sends a request, checks that the body is a JSON array or
// object and decodes it into dst, which must point to a slice.
func (c *Client) getCollection(ctx context.Context, r request, what string, dst any) error {
	v, err := c.getTree(ctx, r)
	if err != nil {
		return err
	}
	switch v.(type) {
	case []any, *jsonObject:
	default:
		return unexpected(what, "a JSON array")
	}
	return decodeInto(v, dst, what)
}

func expectObject(v any, what string) (*jsonObject, error) {
	obj, ok := v.(*jsonObject)
	if !ok {
		return nil, unexpected(what, "a JSON object")
	}
	return obj, nil
}

// decodeInto assigns a parsed value to the value dst points to.
func decodeInto(v any, dst any, what string) error {
	if err := assign(reflect.ValueOf(dst).Elem(), v); err != nil {
		return &InvalidResponseError{Message: fmt.Sprintf("Unexpected %s response: %v", what, err), Err: err}
	}
	return nil
}
