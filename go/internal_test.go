package kmw

import (
	"encoding/json"
	"math"
	"reflect"
	"testing"
)

func TestJSNumber(t *testing.T) {
	tests := map[float64]string{
		0:                    "0",
		math.Copysign(0, -1): "0",
		12.5:                 "12.5",
		-30.25:               "-30.25",
		180:                  "180",
		0.1:                  "0.1",
		1e21:                 "1e+21",
		1.5e-7:               "1.5e-7",
		0.000001:             "0.000001",
		123456789:            "123456789",
	}
	for in, want := range tests {
		if got := jsNumber(in); got != want {
			t.Errorf("jsNumber(%v) = %q, want %q", in, got, want)
		}
	}
}

func TestEncoding(t *testing.T) {
	if got := encodeURIComponent("a/b c!~*'()ä"); got != "a%2Fb%20c!~*'()%C3%A4" {
		t.Errorf("encodeURIComponent = %q", got)
	}
	var q query
	q.add("threshold[temp]", "0.1")
	q.add("query", "Bad Tölz & co")
	q.addString("empty", "")
	q.addNumber("zero", 0)
	if got := q.encode(); got != "?threshold%5Btemp%5D=0.1&query=Bad+T%C3%B6lz+%26+co" {
		t.Errorf("query = %q", got)
	}
}

func TestLocationValidation(t *testing.T) {
	bad := []Location{
		{Lat: 91}, {Lat: -90.5}, {Lon: 180.5}, {Lon: -181},
		{Lat: math.NaN()}, {Lon: math.Inf(1)},
	}
	for _, loc := range bad {
		if _, err := loc.path(); err == nil {
			t.Errorf("%+v accepted", loc)
		}
	}
	if p, err := (Location{Lat: -90, Lon: 180}).path(); err != nil || p != "/-90/180" {
		t.Errorf("path = %q, %v", p, err)
	}
}

func decodeTest[T any](t *testing.T, body string) T {
	t.Helper()
	tree, err := parseJSON([]byte(body))
	if err != nil {
		t.Fatal(err)
	}
	var out T
	if err := decodeInto(tree, &out, "test"); err != nil {
		t.Fatal(err)
	}
	return out
}

func TestDecodeObjectAsSliceKeepsJavaScriptOrder(t *testing.T) {
	got := decodeTest[[]string](t, `{"b":"x","10":"ten","2":"two","a":"y","0":"zero"}`)
	want := []string{"zero", "two", "ten", "x", "y"}
	if !reflect.DeepEqual(got, want) {
		t.Errorf("got %v, want %v", got, want)
	}
}

func TestDecodeNormalization(t *testing.T) {
	type entry struct {
		Name  string   `json:"name"`
		Value *float64 `json:"value"`
		Count int      `json:"count"`
	}
	type doc struct {
		Num     float64          `json:"num"`
		Ptr     *float64         `json:"ptr"`
		Bad     *float64         `json:"bad"`
		Text    string           `json:"text"`
		List    []entry          `json:"list"`
		Missing []entry          `json:"missing"`
		Map     map[string]entry `json:"map"`
		Empty   map[string]entry `json:"empty"`
		Any     any              `json:"any"`
	}
	got := decodeTest[doc](t, `{
		"num": "12.5", "ptr": "3", "bad": "n/a", "text": 7,
		"list": {"0": {"name": "a", "value": "1.5", "count": "2"}},
		"map": [{"name": "temp", "value": 1}, {"noname": true}],
		"empty": [],
		"any": {"k": [1, "2"]}
	}`)
	if got.Num != 12.5 || got.Ptr == nil || *got.Ptr != 3 || got.Bad != nil || got.Text != "7" {
		t.Errorf("scalars: %+v", got)
	}
	if len(got.List) != 1 || *got.List[0].Value != 1.5 || got.List[0].Count != 2 {
		t.Errorf("list: %+v", got.List)
	}
	if got.Missing == nil || len(got.Missing) != 0 {
		t.Errorf("missing collection must be an empty slice, got %#v", got.Missing)
	}
	if len(got.Map) != 1 || got.Map["temp"].Name != "temp" {
		t.Errorf("map: %+v", got.Map)
	}
	if got.Empty == nil || len(got.Empty) != 0 {
		t.Errorf("empty map: %#v", got.Empty)
	}
	if !reflect.DeepEqual(got.Any, map[string]any{"k": []any{1.0, "2"}}) {
		t.Errorf("any: %#v", got.Any)
	}
}

func TestToFloatMatchesJavaScriptNumber(t *testing.T) {
	ok := map[any]float64{"1.5": 1.5, " 2 ": 2, json.Number("3"): 3, 4.0: 4, "1e3": 1000}
	for in, want := range ok {
		if got, valid := toFloat(in); !valid || got != want {
			t.Errorf("toFloat(%#v) = %v, %v", in, got, valid)
		}
	}
	for _, in := range []any{"", " ", "abc", "0x10", "Infinity", "NaN", true, nil} {
		if _, valid := toFloat(in); valid {
			t.Errorf("toFloat(%#v) accepted", in)
		}
	}
}

func TestClimateTuples(t *testing.T) {
	got := decodeTest[ClimateStripes](t, `{"categories":["1961-1990"],"matrix":[[1999,0,-0.4],[2000,"0",null],null,[2001]]}`)
	if len(got.Matrix) != 4 {
		t.Fatalf("matrix = %+v", got.Matrix)
	}
	if c := got.Matrix[0]; c.Year != 1999 || c.Index != 0 || c.Value == nil || *c.Value != -0.4 {
		t.Errorf("cell 0 = %+v", c)
	}
	if c := got.Matrix[1]; c.Year != 2000 || c.Value != nil {
		t.Errorf("cell 1 = %+v", c)
	}
	data, err := json.Marshal(got.Matrix[:2])
	if err != nil || string(data) != `[[1999,0,-0.4],[2000,0,null]]` {
		t.Errorf("marshal = %s, %v", data, err)
	}
	if got.Request == nil {
		t.Error("request must be an empty map, not nil")
	}
}

func TestUnits(t *testing.T) {
	tests := []struct {
		got, want float64
	}{
		{Round(KnotsToKmh(10), 2), 18.52},
		{Round(MpsToKmh(4.2), 1), 15.1},
		{CelsiusToFahrenheit(-40), -40},
		{FahrenheitToCelsius(212), 100},
		{InchToMm(2), 50.8},
		{Round(2.5, 0), 3},
		{Round(-2.5, 0), -2},
		{Round(1.005, 2), 1},
		{Round(1234.5, -2), 1200},
	}
	for i, tt := range tests {
		if tt.got != tt.want {
			t.Errorf("%d: got %v, want %v", i, tt.got, tt.want)
		}
	}
	for _, code := range []float64{-1, 100, 1.5, math.NaN(), math.Inf(1)} {
		if c, ok := ClassifyWmoCode(code); ok {
			t.Errorf("ClassifyWmoCode(%v) = %q", code, c)
		}
	}
	if c, ok := ClassifyWmoCode(95); !ok || c != WmoThunderstorm {
		t.Errorf("ClassifyWmoCode(95) = %q", c)
	}
}
