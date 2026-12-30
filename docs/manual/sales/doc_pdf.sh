#!/bin/bash

# Creates manual for the customers of Lento. This bash file isn't executed in CI, so needs to be done manually.
# output: See ./modules/application/pages/manual.pdf

asciidoctor-pdf ./sales-handleiding.adoc -o ./sales-handleiding.pdf

# The CRM shows this page (route admin.manual.sales) and links to its anchors: one file with the images inside and no
# external fonts or icons. Generate and commit it after every change of the chapters.
asciidoctor -a data-uri -a webfonts! -a icons! ./sales-handleiding.adoc -o ./sales-handleiding.html
