#!/usr/bin/env python3
"""Warm a Magento collection, its product variants and all responsive OV25 images."""
import argparse
from collections import deque
from concurrent.futures import ThreadPoolExecutor, as_completed
from datetime import datetime, timezone
from html.parser import HTMLParser
import json
import os
from pathlib import Path
import re
import sys
import time
from urllib.parse import parse_qs, urljoin, urlsplit
from urllib.request import HTTPRedirectHandler, Request, build_opener, urlopen

IMAGE_ACCEPT = "image/avif,image/webp,image/apng,image/*,*/*;q=0.8"


class StorePage(HTMLParser):
    def __init__(self):
        super().__init__()
        self.links = []
        self.images = []

    def handle_starttag(self, tag, attrs):
        fields = dict(attrs)
        classes = fields.get("class", "").split()
        if tag == "a" and ("ov-card" in classes or "ov-choice" in classes):
            self.links.append(fields["href"])
            if "ov-card" in classes:
                # Product cards link to a particular fabric. Warm its default PDP as well.
                self.links.append(fields["href"].partition("?")[0])
        if tag == "a" and "ov-photo" in classes:
            resize_width(fields["href"])
        if tag == "img" and "ov-gallery-thumb" in classes:
            resize_width(fields["src"])
        if tag == "img" and "srcset" in fields:
            self.images.append(fields)


def fetch(url):
    request = Request(url)
    with urlopen(request, timeout=35) as response:
        page = StorePage()
        page.feed(response.read().decode())
        return response.headers.get("X-Magento-Cache-Debug"), page


def resize_width(url):
    parsed = urlsplit(url)
    query = parse_qs(parsed.query, keep_blank_values=True)
    widths = query.get("w", [])
    if (parsed.scheme != "https" or parsed.netloc != "images.orbital.vision"
            or not re.fullmatch(r"/[a-z0-9]+(?:-[a-z0-9]+)*/[^/]+\.webp", parsed.path)
            or parsed.fragment or set(query) != {"match", "w"} or query["match"] != ["sku"]
            or len(widths) != 1 or not widths[0].isdecimal() or int(widths[0]) <= 0):
        raise ValueError(f"Expected a width-specific OV25 SKU URL in the page: {url}")
    return int(widths[0])


def verify_image(image):
    urls = []
    descriptors = set()
    for candidate in image["srcset"].split(","):
        url, descriptor = candidate.strip().rsplit(" ", 1)
        width = resize_width(url)
        if descriptor != f"{width}w" or width in descriptors:
            raise ValueError(f"Invalid responsive candidate: {candidate}")
        descriptors.add(width)
        urls.append((width, url))
    fallback = image["src"]
    if all(url != fallback for _, url in urls):
        urls.append((resize_width(fallback), fallback))
    return urls


def fresh_seconds(headers):
    control = headers.get("Cache-Control", "").lower()
    if any(token.strip() in {"no-cache", "no-store", "private"} for token in control.split(",")):
        return 0
    max_age = re.search(r"(?:^|,)\s*s-maxage=(\d+)", control) or re.search(r"(?:^|,)\s*max-age=(\d+)", control)
    return max(0, int(max_age[1]) - int(headers.get("Age", 0))) if max_age else 0


class ImageRedirect(HTTPRedirectHandler):
    def __init__(self):
        self.fresh_until = time.monotonic() + 3600

    def redirect_request(self, req, fp, code, msg, headers, newurl):
        target = urlsplit(newurl)
        if code != 307 or target.scheme != "https" or target.netloc != "cdn.orbital.vision":
            raise ValueError(f"Unexpected image redirect from {req.full_url}")
        self.fresh_until = min(self.fresh_until, time.monotonic() + fresh_seconds(headers))
        return super().redirect_request(req, fp, code, msg, headers, newurl)


def fetch_image(url):
    request = Request(url, headers={"Accept": IMAGE_ACCEPT})
    redirect = ImageRedirect()
    with build_opener(redirect).open(request, timeout=30) as response:
        content_type = response.headers.get_content_type()
        if response.status != 200 or not content_type.startswith("image/"):
            raise ValueError(f"Expected an image at {url}, got {response.status} {content_type}")
        size = 0
        while chunk := response.read(64 * 1024):
            size += len(chunk)
        length = response.headers.get("Content-Length")
        if not size or (length is not None and size != int(length)):
            raise ValueError(f"Incomplete image body at {url}")
        return {
            "checked_at": datetime.now(timezone.utc).isoformat(),
            "bytes": size,
            "content_type": content_type,
            "cdn_cache_header": response.headers.get("X-Cache"),
        }, min(redirect.fresh_until, time.monotonic() + fresh_seconds(response.headers))


def warm_images(urls, recent):
    for removed in recent.keys() - urls:
        del recent[removed]
    now = time.monotonic()
    due = sorted(url for url in urls if url not in recent or recent[url][1] <= now)
    errors = []
    with ThreadPoolExecutor(max_workers=4) as workers:
        jobs = {workers.submit(fetch_image, url): url for url in due}
        for job in as_completed(jobs):
            url = jobs[job]
            try:
                recent[url] = job.result()
            except Exception as error:
                errors.append(f"{url}: {error}")
    if errors:
        raise RuntimeError(f"{len(errors)} image fetches failed. First failure: {errors[0]}")
    return len(due)


def warm(collection_url, recent=None, manifest=None):
    if recent is None:
        recent = {}
    origin = urlsplit(collection_url)
    queue = deque([collection_url])
    pages = {}
    image_urls = set()
    widths = set()
    while queue:
        url = queue.popleft()
        if url in pages:
            continue
        state, page = fetch(url)
        parsed_url = urlsplit(url)
        path = parsed_url.path + (f"?{parsed_url.query}" if parsed_url.query else "")
        if not page.images:
            raise ValueError(f"No SSR product images on {path}")
        sizes = [size for image in page.images for size in verify_image(image)]
        widths.update(width for width, _ in sizes)
        candidates = [candidate for _, candidate in sizes]
        image_urls.update(candidates)
        pages[url] = {"first_get": state, "images": candidates, "links": page.links}
        for link in page.links:
            target = urljoin(url, link)
            destination = urlsplit(target)
            if (destination.scheme, destination.netloc) == (origin.scheme, origin.netloc) and target not in pages:
                queue.append(target)
        print(f"{state or '?':>4}  {path}  ({len(page.images)} responsive images)", flush=True)

    fetched = warm_images(image_urls, recent)
    for url, entry in pages.items():
        state, page = fetch(url)
        candidates = [candidate for image in page.images for _, candidate in verify_image(image)]
        if state != "HIT" or entry["images"] != candidates or entry["links"] != page.links:
            raise RuntimeError(f"Page changed or was evicted during the warm: {url} ({state})")
        entry["second_get"] = state

    if manifest:
        report = {
            "completed_at": datetime.now(timezone.utc).isoformat(),
            "html_pages": len(pages), "unique_image_urls": len(image_urls),
            "image_gets_this_pass": fetched, "widths": sorted(widths), "pages": pages,
            "images": {url: recent[url][0] for url in sorted(image_urls)},
        }
        temp = manifest.with_name(f".{manifest.name}.{os.getpid()}.tmp")
        temp.write_text(json.dumps(report, indent=2) + "\n")
        temp.replace(manifest)
    print(f"Verified {len(pages)} HTML cache HITs and {len(image_urls)} unique OV25 image URLs "
          f"({fetched} downloaded this pass, {len(image_urls) - fetched} recently fetched).", flush=True)
    return pages


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("collection_url", help="Absolute URL of the example collection through the page cache")
    parser.add_argument("--watch", action="store_true", help="Repeat every 30 seconds")
    parser.add_argument("--manifest", type=Path, help="Write the latest successful warm to a JSON file")
    args = parser.parse_args()
    if urlsplit(args.collection_url).scheme not in {"http", "https"} or not urlsplit(args.collection_url).netloc:
        parser.error("collection_url must be an absolute HTTP or HTTPS URL")
    if not args.watch:
        warm(args.collection_url, manifest=args.manifest)
    else:
        recent = {}
        while True:
            try:
                warm(args.collection_url, recent, args.manifest)
            except Exception as error:
                print(f"Warm incomplete, retrying in 30 seconds: {error}", file=sys.stderr, flush=True)
            time.sleep(30)
