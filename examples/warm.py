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
from urllib.request import Request, urlopen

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
    query = parse_qs(parsed.query)
    width, = query.get("w", [""])
    if (parsed.scheme != "https" or parsed.netloc != "cdn.orbital.vision"
            or not parsed.path.startswith("/rs/") or set(query) != {"w"}
            or not width.isdecimal() or int(width) <= 0):
        raise ValueError(f"Unexpected OV25 resize URL: {url}")
    return int(width)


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


def fetch_image(url):
    request = Request(url, headers={"Accept": IMAGE_ACCEPT})
    with urlopen(request, timeout=30) as response:
        content_type = response.headers.get_content_type()
        if response.status != 200 or not content_type.startswith("image/") or response.geturl() != url:
            raise ValueError(f"Expected an image at {url}, got {response.status} {content_type}")
        size = 0
        while chunk := response.read(64 * 1024):
            size += len(chunk)
        length = response.headers.get("Content-Length")
        if not size or (length is not None and size != int(length)):
            raise ValueError(f"Incomplete image body at {url}")
        control = response.headers.get("Cache-Control", "").lower()
        max_age = re.search(r"(?:^|,)\s*s-maxage=(\d+)", control) or re.search(r"(?:^|,)\s*max-age=(\d+)", control)
        remaining = max(0, int(max_age[1]) - int(response.headers.get("Age", 0))) if max_age else 0
        if any(token.strip() in {"no-cache", "no-store", "private"} for token in control.split(",")):
            remaining = 0
        return {
            "checked_at": datetime.now(timezone.utc).isoformat(),
            "bytes": size,
            "content_type": content_type,
            "cdn_cache_header": response.headers.get("X-Cache"),
        }, time.monotonic() + min(3600, remaining)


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
