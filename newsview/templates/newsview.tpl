<div class="newsview">
	<div class="page-header">
		<h1>{{$title}}</h1>
		<p class="text-muted small newsview-legal">{{$legal}}</p>
	</div>

	{{if $hero}}
	<div class="panel panel-default newsview-card newsview-hero">
		<div class="panel-body">
			<div class="newsview-card-author">
				{{if $hero.author_avatar}}<img class="img-circle newsview-avatar" src="{{$hero.author_avatar}}" alt="">{{/if}}
				<a class="newsview-author-name" href="{{$hero.author_link}}" target="_blank" rel="noopener">{{$hero.author_name}}</a>
			</div>
			<div class="newsview-card-body newsview-hero-body">{{if $hero.body_html}}{{$hero.body_html nofilter}}{{else}}{{$hero.excerpt}}{{/if}}</div>
			{{if $hero.link}}
			<a class="newsview-link-preview" href="{{$hero.link.url}}" target="_blank" rel="noopener">
				{{if $hero.link.image}}<img class="newsview-link-preview-img" src="{{$hero.link.image}}" alt="">{{/if}}
				<span class="newsview-link-preview-body">
					<strong class="newsview-link-preview-title">{{$hero.link.title}}</strong>
					{{if $hero.link.desc}}<span class="newsview-link-preview-desc">{{$hero.link.desc}}</span>{{/if}}
					{{if $hero.link.publisher}}<span class="text-muted small">{{$hero.link.publisher}}</span>{{/if}}
				</span>
			</a>
			{{/if}}
		</div>
		<div class="panel-footer newsview-card-meta">
			<a href="{{$hero.plink}}" target="_blank" rel="noopener">{{$hero.when}}</a>
		</div>
	</div>
	{{/if}}

	<div class="row">
		{{foreach $items as $item}}
		<div class="col-xs-12 col-sm-6 col-md-4">
			<div class="panel panel-default newsview-card">
				<div class="panel-body">
					<div class="newsview-card-author">
						{{if $item.author_avatar}}<img class="img-circle newsview-avatar" src="{{$item.author_avatar}}" alt="">{{/if}}
						<a class="newsview-author-name" href="{{$item.author_link}}" target="_blank" rel="noopener">{{$item.author_name}}</a>
					</div>
					<div class="newsview-card-body">{{if $item.body_html}}{{$item.body_html nofilter}}{{else}}{{$item.excerpt}}{{/if}}</div>
				</div>
				{{if $item.image}}
				<a href="{{$item.plink}}" target="_blank" rel="noopener"><img class="img-responsive newsview-card-img" src="{{$item.image}}" alt=""></a>
				{{/if}}
				{{if $item.link}}
				<a class="newsview-link-preview" href="{{$item.link.url}}" target="_blank" rel="noopener">
					{{if $item.link.image}}<img class="newsview-link-preview-img" src="{{$item.link.image}}" alt="">{{/if}}
					<span class="newsview-link-preview-body">
						<strong class="newsview-link-preview-title">{{$item.link.title}}</strong>
						{{if $item.link.desc}}<span class="newsview-link-preview-desc">{{$item.link.desc}}</span>{{/if}}
						{{if $item.link.publisher}}<span class="text-muted small">{{$item.link.publisher}}</span>{{/if}}
					</span>
				</a>
				{{/if}}
				<div class="panel-footer newsview-card-meta">
					<a href="{{$item.plink}}" target="_blank" rel="noopener">{{$item.when}}</a>
				</div>
			</div>
		</div>
		{{/foreach}}
	</div>
</div>
