"""Default transport of :class:`kmw.AsyncKachelmann`, built on httpx.

Install it with ``pip install 'kmw-sdk[async]'``.

This module imports httpx; ``import kmw`` does not import this module.
"""

from __future__ import annotations

import httpx

from ._http import HttpRequest, HttpResponse, lower_case_headers

__all__ = ["HttpxTransport"]


class HttpxTransport:
    """Sends requests with an :class:`httpx.AsyncClient`. Redirects are not followed.

    Pass your own ``client`` to configure proxies, certificates or connection
    limits; it is then yours to close. Without one, the transport creates a client
    and :meth:`aclose` closes it.
    """

    def __init__(self, client: httpx.AsyncClient | None = None) -> None:
        self._owns_client = client is None
        self._client = client if client is not None else httpx.AsyncClient()

    async def send(self, request: HttpRequest) -> HttpResponse:
        try:
            response = await self._client.request(
                request.method,
                request.url,
                headers=dict(request.headers),
                timeout=request.timeout,
                follow_redirects=False,
            )
        except httpx.TimeoutException as error:
            raise TimeoutError(str(error) or "request timed out") from error
        return HttpResponse(
            status=response.status_code,
            headers=lower_case_headers(response.headers.multi_items()),
            body=response.content,
        )

    async def aclose(self) -> None:
        """Closes the httpx client if this transport created it."""
        if self._owns_client:
            await self._client.aclose()
