package kmw

import (
	"context"
	"fmt"
	"regexp"
)

const photosBase = "/community/weatherphotos"

var datePattern = regexp.MustCompile(`^\d{4}-\d{2}-\d{2}$`)

// WeatherPhoto is a community or DWD weather photo. Field types were
// inferred from observed responses and may change without notice.
type WeatherPhoto struct {
	ID string `json:"id"`
	// Name is the display name of the uploader.
	Name *string `json:"name"`
	// Datetime is when the photo was taken, as reported by the uploader.
	Datetime  string `json:"datetime"`
	LikeCount int    `json:"likeCount"`
	Views     int    `json:"views"`
	// LocationName is the place name.
	LocationName *string  `json:"locationName"`
	Description  *string  `json:"description"`
	Lat          *float64 `json:"lat"`
	Lon          *float64 `json:"lon"`
	// ImageID is the image ID on the photo CDN.
	ImageID *string `json:"imageId"`
	// URL is the URL of the full-size image.
	URL *string `json:"url,omitempty"`
	// Thumbnail is the URL of a thumbnail.
	Thumbnail *string `json:"thumbnail,omitempty"`
	// Source is "community" or "dwd".
	Source   *string `json:"source,omitempty"`
	External any     `json:"external,omitempty"`
	// WeatherData is the weather report attached to the photo. Its shape is
	// not documented.
	WeatherData any `json:"weatherData,omitempty"`
	// UploadedAt is the upload time. Only set by [PhotosService.Get].
	UploadedAt *string `json:"uploadedAt,omitempty"`

	// EXIF data, if the uploader's camera provided it. The number-or-string
	// fields hold a float64, a string or nil.
	CameraMake        *string `json:"cameraMake,omitempty"`
	CameraModel       *string `json:"cameraModel,omitempty"`
	PhotoOriginalTime *string `json:"photoOriginalTime,omitempty"`
	ExposureTime      any     `json:"exposureTime,omitempty"`
	ApertureValue     any     `json:"apertureValue,omitempty"`
	FocalLength       any     `json:"focalLength,omitempty"`
	FocalLength35mm   any     `json:"focalLength35mm,omitempty"`
	FieldOfView       any     `json:"fieldOfView,omitempty"`
	// Altitude is the altitude from EXIF.
	Altitude any `json:"altitude,omitempty"`
	IsoSpeed any `json:"isoSpeed,omitempty"`
}

// Location returns the position of the photo, if known.
func (p WeatherPhoto) Location() (Location, bool) {
	if p.Lat == nil || p.Lon == nil {
		return Location{}, false
	}
	return Location{Lat: *p.Lat, Lon: *p.Lon}, true
}

// PhotoListOptions are the options of [PhotosService.List].
type PhotoListOptions struct {
	// From is the first day (inclusive), YYYY-MM-DD. Required.
	From string
	// To is the last day (inclusive), YYYY-MM-DD. Required.
	To string
	// WindUnit is the wind unit of the attached weather data: "kmh", "mph",
	// "knot" or "mps". Empty uses the API default.
	WindUnit string
	// Units are the length units of the attached weather data. Empty uses
	// the API default (the client's units are not applied).
	Units Units
}

// PhotosService gives read-only access to the experimental community
// weather photos of kachelmannwetter.com. Get it from [Client.Photos].
//
// These endpoints are not part of the documented v02 API and may change at
// any time. They are public: no credentials are sent. Liking, uploading and
// view counting need a user account and are not supported.
//
// Photos are licensed to Kachelmann GmbH and contain personal data
// (uploader names, locations): respect copyright and data protection law.
type PhotosService struct{ c *Client }

func expectSuccess(v any, what string) (*jsonObject, error) {
	obj, err := expectObject(v, what)
	if err != nil {
		return nil, err
	}
	if status := obj.values["status"]; status != "success" {
		return nil, &InvalidResponseError{Message: fmt.Sprintf("Unexpected %s response: status %s", what, jsString(status))}
	}
	return obj, nil
}

// jsString formats a JSON value roughly like JavaScript's String(value).
func jsString(v any) string {
	switch t := plain(v).(type) {
	case nil:
		return "undefined"
	case string:
		return t
	case float64:
		return jsNumber(t)
	case bool:
		return fmt.Sprint(t)
	case []any:
		return "[array]"
	default:
		return "[object Object]"
	}
}

// Counts returns the number of photos per day, keyed by YYYY-MM-DD.
func (s *PhotosService) Counts(ctx context.Context) (map[string]int, error) {
	v, err := s.c.getTree(ctx, request{path: photosBase + "/counts", auth: authNone})
	if err != nil {
		return nil, err
	}
	obj, err := expectSuccess(v, "photo counts")
	if err != nil {
		return nil, err
	}
	counts, err := expectObject(obj.values["counts"], "photo counts")
	if err != nil {
		return nil, err
	}
	var out map[string]int
	if err := decodeInto(counts, &out, "photo counts"); err != nil {
		return nil, err
	}
	return out, nil
}

// List returns the photos taken between two days.
func (s *PhotosService) List(ctx context.Context, opts PhotoListOptions) ([]WeatherPhoto, error) {
	if !datePattern.MatchString(opts.From) {
		return nil, invalidArgument("from must be a YYYY-MM-DD string")
	}
	if !datePattern.MatchString(opts.To) {
		return nil, invalidArgument("to must be a YYYY-MM-DD string")
	}
	var lengthUnit string
	switch opts.Units {
	case "":
	case Imperial:
		lengthUnit = "anglo"
	case Metric:
		lengthUnit = "metrisch"
	default:
		return nil, opts.Units.validate("units")
	}
	var q query
	q.add("startDate", opts.From)
	q.add("endDate", opts.To)
	q.add("format", "geojson")
	q.addString("windUnit", opts.WindUnit)
	q.addString("lengthUnit", lengthUnit)

	v, err := s.c.getTree(ctx, request{path: photosBase + "/list", query: q, auth: authNone})
	if err != nil {
		return nil, err
	}
	obj, err := expectObject(v, "photo list")
	if err != nil {
		return nil, err
	}
	var features []any
	switch t := obj.values["features"].(type) {
	case []any:
		features = t
	case *jsonObject:
		features = t.jsValues()
	}
	var props []any
	for _, f := range features {
		feature, ok := f.(*jsonObject)
		if !ok {
			continue
		}
		if p, ok := feature.values["properties"].(*jsonObject); ok {
			props = append(props, p)
		}
	}
	out := []WeatherPhoto{}
	if err := decodeInto(props, &out, "photo list"); err != nil {
		return nil, err
	}
	return out, nil
}

// Get returns a single photo. It returns a [NotFoundError] if the photo
// does not exist.
func (s *PhotosService) Get(ctx context.Context, id string) (*WeatherPhoto, error) {
	seg, err := segment(id, "id")
	if err != nil {
		return nil, err
	}
	v, err := s.c.getTree(ctx, request{path: photosBase + "/" + seg, auth: authNone})
	if err != nil {
		return nil, err
	}
	obj, err := expectSuccess(v, "photo")
	if err != nil {
		return nil, err
	}
	photo, err := expectObject(obj.values["photo"], "photo")
	if err != nil {
		return nil, err
	}
	var out WeatherPhoto
	if err := decodeInto(photo, &out, "photo"); err != nil {
		return nil, err
	}
	return &out, nil
}
